<?php

namespace App\Services;

use App\Events\Multiplayer\MatchFound;
use App\Models\MatchmakingTicket;
use App\Models\PlayerProgression;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class MatchmakingService
{
    public const BASE_WINDOW = 150;

    public const WIDE_WINDOW = 400;

    public const WIDEN_AFTER_SECONDS = 15;

    public const ANY_AFTER_SECONDS = 30;

    public const TICKET_TTL_MINUTES = 2;

    public function __construct(
        private readonly MultiplayerRoomService $rooms,
        private readonly PosterSnipeMatchService $posterSnipe,
        private readonly AnimeBlitzMatchService $animeBlitz,
        private readonly AnimeChainMatchService $animeChain,
        private readonly AnimeTicTacToeMatchService $ticTacToe,
        private readonly TheFloorMatchService $theFloor,
    ) {}

    /** @return array<string, mixed> */
    public function joinQueue(PlayerProgression $player, string $gameType): array
    {
        if ($gameType === AnimeFibbageMatchService::GAME_TYPE) {
            abort(422, 'Anime Fibbage is a party game and cannot be queued for ranked 1v1.');
        }
        $this->leaveQueue($player);

        $ticket = MatchmakingTicket::create([
            'player_progression_id' => $player->id,
            'game_type' => $gameType,
            'elo_rating' => (int) $player->elo_rating,
            'status' => 'searching',
            'expires_at' => Carbon::now()->addMinutes(self::TICKET_TTL_MINUTES),
        ]);

        return $this->attemptMatch($ticket, $player);
    }

    public function leaveQueue(PlayerProgression $player): int
    {
        return MatchmakingTicket::where('player_progression_id', $player->id)
            ->where('status', 'searching')->update(['status' => 'cancelled']);
    }

    /**
     * Current ticket state; a still-searching ticket is re-evaluated, so the Elo window widens
     * as it ages and two players who queued in the same instant still pair on the next poll.
     *
     * @return array<string, mixed>
     */
    public function status(PlayerProgression $player): array
    {
        $ticket = MatchmakingTicket::where('player_progression_id', $player->id)->latest('id')->first();

        if ($ticket === null) {
            return ['status' => 'idle'];
        }
        if ($ticket->status === 'searching' && $ticket->expires_at->isFuture()) {
            return $this->attemptMatch($ticket, $player);
        }
        if ($ticket->status === 'matched' && $ticket->room) {
            return ['status' => 'matched', 'ticket_id' => $ticket->id, 'room' => $this->rooms->serializeRoom($ticket->room, $player)];
        }

        return ['status' => $ticket->status === 'searching' ? 'expired' : $ticket->status, 'ticket_id' => $ticket->id];
    }

    /** @return array<string, mixed> */
    private function attemptMatch(MatchmakingTicket $mine, PlayerProgression $player): array
    {
        $paired = DB::transaction(function () use ($mine, $player) {
            $mine = MatchmakingTicket::whereKey($mine->id)->lockForUpdate()->first();
            if ($mine->status !== 'searching') {
                return null;
            }
            $now = Carbon::now();

            $candidates = MatchmakingTicket::query()
                ->where('status', 'searching')
                ->where('game_type', $mine->game_type)
                ->where('expires_at', '>', $now)
                ->where('player_progression_id', '!=', $player->id)
                ->orderByRaw('ABS(elo_rating - ?)', [$mine->elo_rating])
                ->orderBy('id')
                ->limit(50)
                ->lock('for update skip locked')
                ->get();

            $opponent = $candidates->first(fn (MatchmakingTicket $t) => abs($t->elo_rating - $mine->elo_rating) <= $this->window($t, $mine, $now));
            if ($opponent === null) {
                return null;
            }

            $opponentPlayer = PlayerProgression::findOrFail($opponent->player_progression_id);
            // The longer-waiting player hosts the room.
            [$first, $second] = $opponent->id < $mine->id ? [$opponentPlayer, $player] : [$player, $opponentPlayer];
            $room = $this->rooms->createMatchedRoom($first, $second, $mine->game_type);
            if ($room->game_type === PosterSnipeMatchService::GAME_TYPE) {
                $this->posterSnipe->initializeMatch($room);
            } elseif ($room->game_type === AnimeBlitzMatchService::GAME_TYPE) {
                $this->animeBlitz->initializeMatch($room);
            } elseif ($room->game_type === AnimeChainMatchService::GAME_TYPE) {
                $this->animeChain->initializeMatch($room);
            } elseif ($room->game_type === TheFloorMatchService::GAME_TYPE) {
                $this->theFloor->initializeMatch($room);
            } elseif ($room->game_type === AnimeTicTacToeMatchService::GAME_TYPE) {
                $this->ticTacToe->initializeMatch($room);
            }

            foreach ([$mine, $opponent] as $t) {
                $t->update(['status' => 'matched', 'matched_room_id' => $room->id]);
            }

            return ['room' => $room, 'opponent' => $opponentPlayer, 'opponent_ticket' => $opponent];
        });

        if ($paired === null) {
            return [
                'status' => 'searching',
                'ticket_id' => $mine->id,
                'player_channel' => "private-player.{$player->id}",
                'expires_at' => Carbon::instance($mine->expires_at)->utc()->format('Y-m-d\TH:i:s\Z'),
            ];
        }

        // After commit, so a client reacting to MatchFound can read the persisted room.
        MatchFound::dispatch($paired['opponent']->id, $paired['opponent_ticket']->id, $this->rooms->serializeRoom($paired['room'], $paired['opponent']));
        MatchFound::dispatch($player->id, $mine->id, $this->rooms->serializeRoom($paired['room'], $player));

        return ['status' => 'matched', 'ticket_id' => $mine->id, 'room' => $this->rooms->serializeRoom($paired['room'], $player)];
    }

    /** The window widens with whichever of the two tickets has waited longest. */
    private function window(MatchmakingTicket $a, MatchmakingTicket $b, Carbon $now): int
    {
        $age = max($a->created_at->diffInSeconds($now, true), $b->created_at->diffInSeconds($now, true));

        return match (true) {
            $age >= self::ANY_AFTER_SECONDS => PHP_INT_MAX,
            $age >= self::WIDEN_AFTER_SECONDS => self::WIDE_WINDOW,
            default => self::BASE_WINDOW,
        };
    }
}
