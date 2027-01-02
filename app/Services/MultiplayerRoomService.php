<?php

namespace App\Services;

use App\Events\Multiplayer\RoomPlayerKicked;
use App\Events\Multiplayer\RoomRematchOffered;
use App\Events\Multiplayer\RoomStateChanged;
use App\Events\Multiplayer\RoomUpdated;
use App\Models\GameRoom;
use App\Models\GameRoomPlayer;
use App\Models\PlayerProgression;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class MultiplayerRoomService
{
    public const GAME_TYPES = ['poster_snipe_1v1', 'anime_blitz_duel', 'anime_chain', 'tic_tac_toe', 'the_floor', 'fibbage'];

    public const MODES = ['pvp_1v1', 'party'];

    public const COUNTDOWN_SECONDS = 3;

    public const WAITING_TTL_MINUTES = 30;

    /** No 0, O, 1, I or L: they are indistinguishable when read aloud or typed from a screenshot. */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly MascotWardrobeService $wardrobe) {}

    public function createRoom(PlayerProgression $host, string $gameType, string $mode, bool $isRanked = false, array $settings = []): GameRoom
    {
        $isFibbage = $gameType === AnimeFibbageMatchService::GAME_TYPE;
        if ($isFibbage && $mode !== 'party') {
            abort(422, 'Anime Fibbage is a party game (3-8 players).');
        }
        // Fibbage is an unranked 3-8 player party game; other games keep their existing sizing.
        $maxPlayers = $isFibbage ? max(3, min(8, (int) ($settings['max_players'] ?? 8))) : ($mode === 'party' ? 8 : 2);
        $minPlayers = $isFibbage ? 3 : 2;
        $isRanked = $isRanked && ! $isFibbage;

        $room = DB::transaction(function () use ($host, $gameType, $mode, $isRanked, $settings, $maxPlayers, $minPlayers) {
            $room = GameRoom::create([
                'code' => $this->uniqueCode(),
                'game_type' => $gameType,
                'mode' => $mode,
                'is_ranked' => $isRanked,
                'status' => 'waiting',
                'host_progression_id' => $host->id,
                'max_players' => $maxPlayers,
                'min_players' => $minPlayers,
                'settings' => $settings ?: null,
                'expires_at' => Carbon::now()->addMinutes(self::WAITING_TTL_MINUTES),
            ]);
            $this->seat($room, $host, 1);

            return $room;
        });

        $this->broadcastRoom($room);

        return $room;
    }

    /** Creates an already-full ranked room for two matched players (countdown, both ready). */
    public function createMatchedRoom(PlayerProgression $a, PlayerProgression $b, string $gameType): GameRoom
    {
        $room = GameRoom::create([
            'code' => $this->uniqueCode(),
            'game_type' => $gameType,
            'mode' => 'pvp_1v1',
            'is_ranked' => true,
            'status' => 'countdown',
            'host_progression_id' => $a->id,
            'max_players' => 2,
            'min_players' => 2,
            'started_at' => Carbon::now(),
            'expires_at' => Carbon::now()->addMinutes(self::WAITING_TTL_MINUTES),
        ]);
        $this->seat($room, $a, 1, ready: true);
        $this->seat($room, $b, 2, ready: true);

        return $room;
    }

    public function joinRoom(PlayerProgression $player, string $code): GameRoom
    {
        $room = DB::transaction(function () use ($player, $code) {
            $room = $this->lockedRoom($code);

            if ($room->players()->where('player_progression_id', $player->id)->exists()) {
                return $room; // idempotent rejoin
            }
            if ($room->status !== 'waiting') {
                abort(409, 'This room is no longer accepting players.');
            }
            $taken = $room->players()->pluck('seat_number')->all();
            if (count($taken) >= $room->max_players) {
                abort(409, 'This room is full.');
            }
            $seat = collect(range(1, $room->max_players))->first(fn ($s) => ! in_array($s, $taken, true));
            $this->seat($room, $player, $seat);

            return $room;
        });

        $this->broadcastRoom($room);

        return $room;
    }

    public function setReady(PlayerProgression $player, string $code, bool $isReady): GameRoom
    {
        $room = DB::transaction(function () use ($player, $code, $isReady) {
            $room = $this->lockedRoom($code);
            $row = $this->participant($room, $player);
            if ($room->status !== 'waiting') {
                abort(409, 'The room has already started.');
            }
            $row->update(['is_ready' => $isReady, 'last_seen_at' => Carbon::now()]);

            return $room;
        });

        $this->broadcastRoom($room);

        return $room;
    }

    /**
     * Leaving a live match forfeits it: deleting the seat would dodge the loss and
     * leave the opponent in a match that can never be settled.
     */
    public function leaveRoom(PlayerProgression $player, string $code): GameRoom
    {
        $live = $this->findRoom($code);
        if ($live->state !== null && in_array($live->status, ['countdown', 'in_progress'], true)) {
            match ($live->game_type) {
                PosterSnipeMatchService::GAME_TYPE => app(PosterSnipeMatchService::class)->forfeit($live, $player),
                AnimeBlitzMatchService::GAME_TYPE => app(AnimeBlitzMatchService::class)->forfeit($live, $player),
                AnimeChainMatchService::GAME_TYPE => app(AnimeChainMatchService::class)->forfeit($live, $player),
                TheFloorMatchService::GAME_TYPE => app(TheFloorMatchService::class)->forfeit($live, $player),
                AnimeTicTacToeMatchService::GAME_TYPE => app(AnimeTicTacToeMatchService::class)->forfeit($live, $player),
                AnimeFibbageMatchService::GAME_TYPE => app(AnimeFibbageMatchService::class)->leaveMatch($live, $player),
            };

            return $live->refresh();
        }

        $room = DB::transaction(function () use ($player, $code) {
            $room = $this->lockedRoom($code);
            $this->participant($room, $player)->delete();

            $remaining = $room->players()->get();
            if ($remaining->isEmpty()) {
                $room->update(['status' => 'cancelled', 'ended_at' => Carbon::now()]);
            } elseif ($room->host_progression_id === $player->id) {
                // Host migration: earliest-seated remaining player takes over (the room stays open).
                $next = $remaining->sortBy([['seat_number', 'asc'], ['id', 'asc']])->first();
                $room->update(['host_progression_id' => $next->player_progression_id]);
                if ($room->status === 'waiting') {
                    $next->update(['is_ready' => true]); // the host is always ready by lobby convention
                }
            }

            return $room;
        });

        $this->broadcastRoom($room);

        return $room;
    }

    /**
     * Instant rematch: always an unranked waiting room, idempotent per finished room.
     *
     * @return array{0: GameRoom, 1: bool} [rematch room, created]
     */
    public function rematch(PlayerProgression $caller, string $code): array
    {
        $offer = null;
        [$new, $created, $joined] = DB::transaction(function () use ($caller, $code, &$offer) {
            $old = $this->lockedRoom($code);
            $this->participant($old, $caller);
            if ($old->status !== 'finished') {
                abort(409, 'Only a finished room can be rematched.');
            }
            $state = $old->state ?? [];
            $existing = isset($state['rematch_room_code']) ? $this->lockedRoom($state['rematch_room_code']) : null;

            if ($existing !== null && $existing->status === 'waiting') {
                if ($existing->players()->where('player_progression_id', $caller->id)->exists()) {
                    return [$existing, false, false];
                }
                $taken = $existing->players()->pluck('seat_number')->all();
                if (count($taken) >= $existing->max_players) {
                    abort(409, 'The rematch room is full.');
                }
                $seat = collect(range(1, $existing->max_players))->first(fn ($s) => ! in_array($s, $taken, true));
                $this->seat($existing, $caller, $seat);

                return [$existing, false, true];
            }
            if ($existing !== null && ! in_array($existing->status, ['cancelled', 'finished'], true)) {
                abort(409, 'The rematch has already started.');
            }

            $new = GameRoom::create([
                'code' => $this->uniqueCode(),
                'game_type' => $old->game_type,
                'mode' => $old->mode,
                'is_ranked' => false, // anti Elo-farming: rematches are always friendly
                'status' => 'waiting',
                'host_progression_id' => $caller->id,
                'max_players' => $old->max_players,
                'min_players' => $old->min_players,
                'settings' => $old->settings,
                'expires_at' => Carbon::now()->addMinutes(self::WAITING_TTL_MINUTES),
            ]);
            $this->seat($new, $caller, 1, ready: true);
            $state['rematch_room_code'] = $new->code;
            $old->state = $state;
            $old->save();

            $offer = new RoomRematchOffered($old->code, [
                'old_room_code' => $old->code,
                'rematch_room_code' => $new->code,
                'offered_by_progression_id' => $caller->id,
                'offered_by_name' => LeagueService::displayName($caller),
                'game_type' => $old->game_type,
                'server_now' => $this->iso(Carbon::now()),
            ]);

            return [$new, true, false];
        });

        if ($offer !== null) {
            event($offer);
        }
        if ($created || $joined) {
            $this->broadcastRoom($new);
        }

        return [$new, $created];
    }

    /** Most recent live room the player still sits in (crash / restart / network-drop resume). */
    public function activeRoom(PlayerProgression $player): ?GameRoom
    {
        $cutoff = Carbon::now()->subMinutes(self::WAITING_TTL_MINUTES);

        return GameRoom::query()
            ->whereHas('players', fn ($q) => $q->where('player_progression_id', $player->id))
            ->whereIn('status', ['waiting', 'countdown', 'in_progress'])
            ->where('updated_at', '>=', $cutoff)
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->get()
            ->first(fn (GameRoom $room) => ! in_array($player->id, $room->state['left_progression_ids'] ?? [], true));
    }

    /**
     * Lightweight pre-join metadata for deep links. Never includes room state.
     *
     * @return array<string, mixed>
     */
    public function previewRoom(GameRoom $room, PlayerProgression $viewer): array
    {
        $room->load('players', 'host');
        $count = $room->players->count();
        $inRoom = $room->players->contains('player_progression_id', $viewer->id);
        $closed = in_array($room->status, ['finished', 'cancelled'], true);

        $reason = null;
        if ($closed) {
            $reason = 'ROOM_CLOSED';
        } elseif (! $inRoom) {
            $reason = match (true) {
                $room->status !== 'waiting' => 'ALREADY_STARTED',
                $count >= $room->max_players => 'ROOM_FULL',
                default => null,
            };
        }
        $host = $room->host;

        return [
            'code' => $room->code,
            'game_type' => $room->game_type,
            'status' => $room->status,
            'is_ranked' => $room->is_ranked,
            'player_count' => $count,
            'max_players' => $room->max_players,
            'min_players' => $room->min_players,
            'host' => $host === null ? null : [
                'progression_id' => $host->id,
                'display_name' => LeagueService::displayName($host),
                'mascot' => $this->wardrobe->compactLoadout($host),
            ],
            'can_join' => $reason === null,
            'cannot_join_reason' => $reason,
        ];
    }

    public function kickPlayer(PlayerProgression $host, string $code, int $targetId): GameRoom
    {
        $room = DB::transaction(function () use ($host, $code, $targetId) {
            $room = $this->lockedRoom($code);
            $this->participant($room, $host);
            if ($room->host_progression_id !== $host->id) {
                abort(403, 'Only the host can remove players.');
            }
            if ($room->status !== 'waiting') {
                abort(409, 'Players can only be removed while the room is waiting.');
            }
            if ($targetId === $host->id) {
                abort(422, 'The host cannot be removed.');
            }
            $row = $room->players()->where('player_progression_id', $targetId)->first()
                ?? abort(404, 'That player is not in this room.');
            $row->delete();

            return $room;
        });

        RoomPlayerKicked::dispatch($room->code, $targetId, $this->iso(Carbon::now()));
        $this->broadcastRoom($room);

        return $room;
    }

    public function startRoom(PlayerProgression $host, string $code): GameRoom
    {
        $room = DB::transaction(function () use ($host, $code) {
            $room = $this->lockedRoom($code);
            $this->participant($room, $host);

            if ($room->host_progression_id !== $host->id) {
                abort(403, 'Only the host can start the room.');
            }
            if ($room->status !== 'waiting') {
                abort(409, 'The room has already started.');
            }
            $players = $room->players()->get();
            if ($players->count() < $room->min_players) {
                abort(422, "At least {$room->min_players} players are needed to start.");
            }
            if ($players->where('player_progression_id', '!=', $host->id)->contains(fn ($p) => ! $p->is_ready)) {
                abort(422, 'Every player must be ready before starting.');
            }
            $room->update(['status' => 'countdown', 'started_at' => Carbon::now()]);
            if ($room->game_type === PosterSnipeMatchService::GAME_TYPE) {
                app(PosterSnipeMatchService::class)->initializeMatch($room);
            } elseif ($room->game_type === AnimeBlitzMatchService::GAME_TYPE) {
                app(AnimeBlitzMatchService::class)->initializeMatch($room);
            } elseif ($room->game_type === AnimeChainMatchService::GAME_TYPE) {
                app(AnimeChainMatchService::class)->initializeMatch($room);
            } elseif ($room->game_type === TheFloorMatchService::GAME_TYPE) {
                app(TheFloorMatchService::class)->initializeMatch($room);
            } elseif ($room->game_type === AnimeTicTacToeMatchService::GAME_TYPE) {
                app(AnimeTicTacToeMatchService::class)->initializeMatch($room);
            } elseif ($room->game_type === AnimeFibbageMatchService::GAME_TYPE) {
                app(AnimeFibbageMatchService::class)->initializeMatch($room);
            }

            return $room;
        });

        RoomStateChanged::dispatch($room->code, $room->status, self::COUNTDOWN_SECONDS, $this->iso($room->started_at));
        $this->broadcastRoom($room);

        return $room;
    }

    public function findRoom(string $code): GameRoom
    {
        return GameRoom::where('code', strtoupper($code))->first() ?? abort(404, 'Room not found.');
    }

    public function activeParticipant(PlayerProgression $player, string $code): ?GameRoomPlayer
    {
        return GameRoomPlayer::query()
            ->whereHas('room', fn ($q) => $q->where('code', strtoupper($code)))
            ->where('player_progression_id', $player->id)
            ->first();
    }

    /**
     * Zero-N+1 snapshot. Broadcasts use a null viewer (is_me/is_host are false); clients match
     * `progression_id` against `my_progression_id` from their REST response.
     *
     * @return array<string, mixed>
     */
    public function serializeRoom(GameRoom $room, ?PlayerProgression $viewer = null): array
    {
        $room->load('players.playerProgression.mascotLoadouts.item');
        $viewerId = $viewer?->id;

        return [
            'code' => $room->code,
            'game_type' => $room->game_type,
            'mode' => $room->mode,
            'is_ranked' => $room->is_ranked,
            'status' => $room->status,
            'host_progression_id' => $room->host_progression_id,
            'max_players' => $room->max_players,
            'min_players' => $room->min_players,
            'settings' => $room->settings,
            'started_at' => $this->iso($room->started_at),
            'expires_at' => $this->iso($room->expires_at),
            'my_progression_id' => $viewerId,
            'is_host' => $viewerId !== null && $room->host_progression_id === $viewerId,
            'ws_channel' => "private-room.{$room->code}",
            'players' => $room->players->map(fn (GameRoomPlayer $row) => [
                'progression_id' => $row->player_progression_id,
                'display_name' => LeagueService::displayName($row->playerProgression),
                'level' => (int) $row->playerProgression->level,
                'rank_tier' => $row->playerProgression->rank_tier,
                'elo_rating' => (int) $row->playerProgression->elo_rating,
                'mascot_loadout' => $this->wardrobe->compactLoadout($row->playerProgression),
                'seat_number' => $row->seat_number,
                'is_ready' => $row->is_ready,
                'is_connected' => $row->is_connected,
                'score' => $row->score,
                'is_host' => $row->player_progression_id === $room->host_progression_id,
                'is_me' => $viewerId !== null && $row->player_progression_id === $viewerId,
            ])->values()->all(),
        ];
    }

    private function broadcastRoom(GameRoom $room): void
    {
        RoomUpdated::dispatch($room->code, $this->serializeRoom($room));
    }

    private function seat(GameRoom $room, PlayerProgression $player, int $seat, bool $ready = false): GameRoomPlayer
    {
        return $room->players()->create([
            'player_progression_id' => $player->id,
            'seat_number' => $seat,
            'is_ready' => $ready,
            'last_seen_at' => Carbon::now(),
            'joined_at' => Carbon::now(),
        ]);
    }

    private function lockedRoom(string $code): GameRoom
    {
        return GameRoom::where('code', strtoupper($code))->lockForUpdate()->first() ?? abort(404, 'Room not found.');
    }

    private function participant(GameRoom $room, PlayerProgression $player): GameRoomPlayer
    {
        return $room->players()->where('player_progression_id', $player->id)->first()
            ?? abort(403, 'You are not in this room.');
    }

    private function uniqueCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (GameRoom::where('code', $code)->exists());

        return $code;
    }

    private function iso(?\DateTimeInterface $at): ?string
    {
        return $at === null ? null : Carbon::instance($at)->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
