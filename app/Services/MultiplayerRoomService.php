<?php

namespace App\Services;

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

    public function leaveRoom(PlayerProgression $player, string $code): GameRoom
    {
        $room = DB::transaction(function () use ($player, $code) {
            $room = $this->lockedRoom($code);
            $this->participant($room, $player)->delete();

            $remaining = $room->players()->get();
            if ($remaining->isEmpty()) {
                $room->update(['status' => 'cancelled', 'ended_at' => Carbon::now()]);
            } elseif ($room->host_progression_id === $player->id) {
                $room->update(['host_progression_id' => $remaining->first()->player_progression_id]);
            }

            return $room;
        });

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
        return GameRoom::where('code', strtoupper($code))->firstOrFail();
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
        return GameRoom::where('code', strtoupper($code))->lockForUpdate()->firstOrFail();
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
