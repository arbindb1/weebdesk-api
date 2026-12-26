<?php

namespace App\Services;

use App\Events\Multiplayer\TheFloor\FloorCardPassed;
use App\Events\Multiplayer\TheFloor\FloorCardSolved;
use App\Events\Multiplayer\TheFloor\FloorDuelStarted;
use App\Events\Multiplayer\TheFloor\FloorFinished;
use App\Events\Multiplayer\TheFloor\FloorMatchEvent;
use App\Models\Anime;
use App\Models\GameRoom;
use App\Models\MatchRecord;
use App\Models\PlayerProgression;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Server-authoritative "The Floor" 1v1 chess-clock poster duel. The whole match lives in `game_rooms.state`
 * (the deck with answers is server-only). Only the active player's clock runs; it freezes on a correct solve
 * (control passes), keeps running on a wrong guess, and loses PASS_PENALTY_MS on a pass. Clients drive the
 * clock by calling tick().
 */
class TheFloorMatchService
{
    public const GAME_TYPE = 'the_floor';

    public const COUNTDOWN_SECONDS = 3;

    public const DEFAULT_CLOCK_MS = 45000;

    public const PASS_PENALTY_MS = 3000;

    public const RECENT_CARDS = 10;

    public function __construct(
        private readonly MultiplayerRoomService $rooms,
        private readonly EloRatingService $elo,
        private readonly ProgressionService $progression,
        private readonly LeagueService $leagues,
        private readonly AnimeChainHelper $helper,
        private readonly TheFloorDeckBuilder $deckBuilder,
    ) {}

    /** Builds the deck and starts the countdown. Call inside the transaction that moved the room to `countdown`. */
    public function initializeMatch(GameRoom $room): void
    {
        $ids = $this->seatedIds($room);
        $built = $this->deckBuilder->build((string) ($room->settings['category'] ?? 'auto'));
        $clockMs = (int) max(30, min(60, (int) ($room->settings['clock_seconds'] ?? self::DEFAULT_CLOCK_MS / 1000))) * 1000;
        $now = Carbon::now();

        $room->state = [
            'phase' => 'countdown',
            'category' => $built['category'],
            'starting_clock_ms' => $clockMs,
            'pass_penalty_ms' => self::PASS_PENALTY_MS,
            'active_progression_id' => $ids[0],
            'clocks_ms' => array_fill_keys($ids, $clockMs),
            'scores' => array_fill_keys($ids, 0),
            'passes' => array_fill_keys($ids, 0),
            'streaks' => array_fill_keys($ids, 0),
            'card_index' => 0,
            'turn_started_at' => $this->iso($now),
            'phase_started_at' => $this->iso($now),
            'phase_ends_at' => $this->iso($now->copy()->addSeconds(self::COUNTDOWN_SECONDS)),
            'deck' => $built['deck'],
            'recent_cards' => [],
            'last_action' => null,
            'last_resolved_card' => null,
            'settlement' => null,
        ];
        $room->save();
    }

    /** @return array<string, mixed> */
    public function getSanitizedState(GameRoom $room, PlayerProgression $viewer): array
    {
        $this->advanceIfDue($room);

        return $this->view($room, $viewer);
    }

    /** @return array<string, mixed> */
    public function tick(GameRoom $room, PlayerProgression $caller): array
    {
        $this->participantOrFail($room, $caller);
        $this->advanceIfDue($room);

        return $this->view($room, $caller);
    }

    /** @return list<array{anime_id: int, title: string}> */
    public function suggestTitles(GameRoom $room, PlayerProgression $player, string $query): array
    {
        $this->participantOrFail($room, $player);
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            return [];
        }

        return $this->helper->search($query, 6)->map(fn (Anime $a) => [
            'anime_id' => $a->id,
            'title' => $this->helper->displayTitle($a) ?? $a->title,
        ])->all();
    }

    /** @return array{accepted: bool, message?: string, state: array<string, mixed>} */
    public function submitGuess(GameRoom $room, PlayerProgression $player, ?int $animeId, ?string $rawTitle): array
    {
        $this->participantOrFail($room, $player);
        $result = ['accepted' => false];

        $this->transact($room->id, function (GameRoom $locked, array &$events) use ($player, $animeId, $rawTitle, &$result) {
            $state = $this->activeStateOrFail($locked, $player);
            $now = Carbon::now();
            $elapsedMs = $this->elapsedMs($state, $now);
            $remainingMs = (int) $state['clocks_ms'][$player->id] - $elapsedMs;
            $card = $state['deck'][$state['card_index']];

            if ($remainingMs <= 0) {
                $state['clocks_ms'][$player->id] = 0;
                $state['last_resolved_card'] = $this->resolved($card, 'passed', $player->id, $elapsedMs);
                $locked->state = $state;
                $locked->save();
                if ($finished = $this->settleMatch($locked, 'clock_expired', $this->opponentOf($locked, $player->id))) {
                    $events[] = $finished;
                }
                $result = ['accepted' => false, 'message' => "Time's up!"];

                return;
            }

            $matches = ($animeId !== null && $animeId === (int) $card['anime_id'])
                || ($rawTitle !== null && ($key = $this->helper->key($rawTitle)) !== '' && in_array($key, $card['accepted_titles'], true));
            if (! $matches) {
                // Clock keeps ticking: nothing is persisted.
                $result = ['accepted' => false, 'message' => 'Not quite — keep guessing or Pass!'];

                return;
            }

            $opponentId = $this->opponentOf($locked, $player->id);
            $resolved = $this->resolved($card, 'solved', $player->id, $elapsedMs);
            $state['clocks_ms'][$player->id] = $remainingMs;
            $state['scores'][$player->id]++;
            $state['streaks'][$player->id]++;
            $this->pushResolved($state, $resolved);
            $state['last_action'] = [
                'type' => 'solved', 'progression_id' => $player->id, 'display_title' => $card['display_title'],
                'penalty_ms' => 0, 'elapsed_ms' => $elapsedMs,
            ];
            $state['card_index']++;
            $result = ['accepted' => true];

            if ($state['card_index'] >= count($state['deck'])) {
                $locked->state = $state;
                $locked->save();
                if ($finished = $this->settleMatch($locked, 'deck_exhausted')) {
                    $events[] = $finished;
                }

                return;
            }

            $state['active_progression_id'] = $opponentId;
            $state['turn_started_at'] = $this->iso($now);
            $state['phase_ends_at'] = $this->iso($now->copy()->addMilliseconds((int) $state['clocks_ms'][$opponentId]));
            $locked->state = $state;
            $locked->save();
            $this->syncScores($locked, $state['scores']);

            $events[] = new FloorCardSolved($locked->code, [
                'solved_by_progression_id' => $player->id,
                'resolved_card' => $resolved,
                'active_progression_id' => $opponentId,
                'clocks_ms' => $state['clocks_ms'],
                'scores' => $state['scores'],
                'passes' => $state['passes'],
                'streaks' => $state['streaks'],
                'current_card' => $this->publicCard($state),
                'turn_started_at' => $state['turn_started_at'],
                'phase_ends_at' => $state['phase_ends_at'],
                'last_action' => $state['last_action'],
                'server_now' => $this->iso($now),
            ]);
        });

        return $result + ['state' => $this->view($room, $player)];
    }

    /** @return array<string, mixed> */
    public function passCard(GameRoom $room, PlayerProgression $player): array
    {
        $this->participantOrFail($room, $player);

        $this->transact($room->id, function (GameRoom $locked, array &$events) use ($player) {
            $state = $this->activeStateOrFail($locked, $player);
            $now = Carbon::now();
            $elapsedMs = $this->elapsedMs($state, $now);
            $penalty = (int) $state['pass_penalty_ms'];
            $remaining = (int) $state['clocks_ms'][$player->id] - $elapsedMs - $penalty;
            $card = $state['deck'][$state['card_index']];

            $resolved = $this->resolved($card, 'passed', $player->id, $elapsedMs);
            $this->pushResolved($state, $resolved);
            $state['last_resolved_card'] = $resolved;
            $state['streaks'][$player->id] = 0;
            $state['passes'][$player->id]++;
            $state['last_action'] = [
                'type' => 'passed', 'progression_id' => $player->id, 'display_title' => $card['display_title'],
                'penalty_ms' => $penalty, 'elapsed_ms' => $elapsedMs,
            ];
            $state['card_index']++;

            if ($remaining <= 0) {
                $state['clocks_ms'][$player->id] = 0;
                $locked->state = $state;
                $locked->save();
                if ($finished = $this->settleMatch($locked, 'clock_expired', $this->opponentOf($locked, $player->id))) {
                    $events[] = $finished;
                }

                return;
            }

            $state['clocks_ms'][$player->id] = $remaining;
            if ($state['card_index'] >= count($state['deck'])) {
                $locked->state = $state;
                $locked->save();
                if ($finished = $this->settleMatch($locked, 'deck_exhausted')) {
                    $events[] = $finished;
                }

                return;
            }

            $state['turn_started_at'] = $this->iso($now);
            $state['phase_ends_at'] = $this->iso($now->copy()->addMilliseconds($remaining));
            $locked->state = $state;
            $locked->save();

            $events[] = new FloorCardPassed($locked->code, [
                'passed_by_progression_id' => $player->id,
                'resolved_card' => $resolved,
                'active_progression_id' => $player->id,
                'clocks_ms' => $state['clocks_ms'],
                'scores' => $state['scores'],
                'passes' => $state['passes'],
                'current_card' => $this->publicCard($state),
                'turn_started_at' => $state['turn_started_at'],
                'phase_ends_at' => $state['phase_ends_at'],
                'last_action' => $state['last_action'],
                'server_now' => $this->iso($now),
            ]);
        });

        return $this->view($room, $player);
    }

    /** @return array<string, mixed> */
    public function forfeit(GameRoom $room, PlayerProgression $player): array
    {
        $this->participantOrFail($room, $player);

        $this->transact($room->id, function (GameRoom $locked, array &$events) use ($player) {
            if (in_array($locked->status, ['finished', 'cancelled'], true)) {
                return;
            }
            $this->stateOrFail($locked);
            if ($finished = $this->settleMatch($locked, 'forfeit', $this->opponentOf($locked, $player->id))) {
                $events[] = $finished;
            }
        });

        return $this->view($room, $player);
    }

    /**
     * @param  ?int  $winnerId  explicit for clock_expired / forfeit; deck_exhausted is decided here (clock, then solves)
     */
    public function settleMatch(GameRoom $lockedRoom, string $reason, ?int $winnerId = null): ?FloorFinished
    {
        if ($lockedRoom->status === 'finished') {
            return null;
        }
        $state = $lockedRoom->state;
        $ids = $this->seatedIds($lockedRoom);
        [$idA, $idB] = $ids;
        $clocks = $state['clocks_ms'];
        $scores = $state['scores'];

        if ($reason === 'deck_exhausted') {
            $winnerId = match (true) {
                (int) $clocks[$idA] !== (int) $clocks[$idB] => (int) $clocks[$idA] > (int) $clocks[$idB] ? $idA : $idB,
                (int) $scores[$idA] !== (int) $scores[$idB] => (int) $scores[$idA] > (int) $scores[$idB] ? $idA : $idB,
                default => null,
            };
        }
        $scoreA = (int) $scores[$idA];
        $scoreB = (int) $scores[$idB];

        $key = "room:{$lockedRoom->id}:{$lockedRoom->game_type}";
        $a = PlayerProgression::findOrFail($idA);
        $b = PlayerProgression::findOrFail($idB);
        $metadata = [
            'room_code' => $lockedRoom->code, 'reason' => $reason, 'category' => $state['category']['slug'],
            'scores' => [$idA => $scoreA, $idB => $scoreB],
            'remaining_clock_ms' => [$idA => (int) $clocks[$idA], $idB => (int) $clocks[$idB]],
            'passes' => $state['passes'],
        ];

        $match = $lockedRoom->is_ranked
            ? $this->elo->settlePvpMatch($a, $b, $winnerId, self::GAME_TYPE, $key, $scoreA, $scoreB, $metadata)['match']
            : $this->recordCasualMatch($a, $b, $winnerId, $key, $scoreA, $scoreB, $metadata);

        $rows = $match->participants->keyBy('player_progression_id');
        $settlement = [
            'winner_progression_id' => $winnerId,
            'is_draw' => $winnerId === null,
            'reason' => $reason,
            'match_record_id' => $match->id,
            'players' => collect($ids)->mapWithKeys(fn ($id) => [$id => [
                'score' => (int) $scores[$id],
                'passes' => (int) $state['passes'][$id],
                'remaining_clock_ms' => (int) $clocks[$id],
                'result' => $rows[$id]->result,
                'elo_before' => (int) $rows[$id]->elo_before,
                'elo_after' => (int) $rows[$id]->elo_after,
                'elo_delta' => (int) $rows[$id]->elo_delta,
                'xp_earned' => (int) $rows[$id]->xp_earned,
                'coins_earned' => (int) $rows[$id]->coins_earned,
            ]])->all(),
        ];

        $now = Carbon::now();
        $state['phase'] = 'finished';
        $state['phase_started_at'] = $this->iso($now);
        $state['phase_ends_at'] = $state['phase_started_at'];
        $state['settlement'] = $settlement;
        $lockedRoom->state = $state;
        $lockedRoom->status = 'finished';
        $lockedRoom->ended_at = $now;
        $lockedRoom->save();
        $this->syncScores($lockedRoom, $scores);

        return new FloorFinished($lockedRoom->code, [
            'phase' => 'finished',
            'clocks_ms' => $clocks,
            'scores' => $scores,
            'passes' => $state['passes'],
            'last_resolved_card' => $state['last_resolved_card'],
            'settlement' => $settlement,
            'server_now' => $this->iso($now),
        ]);
    }

    // ---------------------------------------------------------------- clock

    private function advanceIfDue(GameRoom $room): void
    {
        $state = $room->state;
        if ($state === null || $room->game_type !== self::GAME_TYPE || in_array($room->status, ['finished', 'cancelled'], true) || ! $this->isDue($state)) {
            return;
        }
        $this->transact($room->id, fn (GameRoom $locked, array &$events) => $this->advanceLocked($locked, $events));
    }

    /** One idempotent clock step; re-checks the deadline under the row lock. */
    private function advanceLocked(GameRoom $locked, array &$events): void
    {
        $state = $locked->state;
        if ($state === null || in_array($locked->status, ['finished', 'cancelled'], true) || ! $this->isDue($state)) {
            return;
        }
        $now = Carbon::now();

        if ($state['phase'] === 'countdown') {
            $activeId = (int) $state['active_progression_id'];
            $locked->status = 'in_progress';
            $state['phase'] = 'duel_active';
            $state['phase_started_at'] = $this->iso($now);
            $state['turn_started_at'] = $this->iso($now);
            $state['phase_ends_at'] = $this->iso($now->copy()->addMilliseconds((int) $state['clocks_ms'][$activeId]));
            $locked->state = $state;
            $locked->save();

            $events[] = new FloorDuelStarted($locked->code, [
                'phase' => 'duel_active',
                'category' => $state['category'],
                'active_progression_id' => $activeId,
                'clocks_ms' => $state['clocks_ms'],
                'scores' => $state['scores'],
                'passes' => $state['passes'],
                'current_card' => $this->publicCard($state),
                'deck_total' => count($state['deck']),
                'turn_started_at' => $state['turn_started_at'],
                'phase_ends_at' => $state['phase_ends_at'],
                'server_now' => $this->iso($now),
            ]);

            return;
        }
        if ($state['phase'] !== 'duel_active') {
            return;
        }

        $activeId = (int) $state['active_progression_id'];
        $card = $state['deck'][$state['card_index']];
        $state['clocks_ms'][$activeId] = 0;
        $state['last_resolved_card'] = $this->resolved($card, 'passed', $activeId, $this->elapsedMs($state, $now));
        $locked->state = $state;
        $locked->save();
        if ($finished = $this->settleMatch($locked, 'clock_expired', $this->opponentOf($locked, $activeId))) {
            $events[] = $finished;
        }
    }

    // ---------------------------------------------------------------- views

    /** @return array<string, mixed> */
    private function view(GameRoom $room, PlayerProgression $viewer): array
    {
        $room->refresh();
        $state = $this->stateOrFail($room);

        return [
            'room' => $this->rooms->serializeRoom($room, $viewer),
            'phase' => $state['phase'],
            'category' => $state['category'],
            'starting_clock_ms' => $state['starting_clock_ms'],
            'pass_penalty_ms' => $state['pass_penalty_ms'],
            'active_progression_id' => $state['active_progression_id'],
            'clocks_ms' => $state['clocks_ms'],
            'scores' => $state['scores'],
            'passes' => $state['passes'],
            'streaks' => $state['streaks'],
            'deck_total' => count($state['deck']),
            'current_card' => $state['phase'] === 'duel_active' ? $this->publicCard($state) : null,
            'recent_cards' => $state['recent_cards'],
            'last_action' => $state['last_action'],
            'turn_started_at' => $state['turn_started_at'],
            'phase_started_at' => $state['phase_started_at'],
            'phase_ends_at' => $state['phase_ends_at'],
            'server_now' => $this->iso(Carbon::now()),
            'settlement' => $state['phase'] === 'finished' ? $state['settlement'] : null,
        ];
    }

    /** @return array{index: int, image_url: string} */
    private function publicCard(array $state): array
    {
        $card = $state['deck'][$state['card_index']];

        return ['index' => (int) $card['index'], 'image_url' => $card['image_url']];
    }

    /** @return array<string, mixed> */
    private function resolved(array $card, string $outcome, int $by, int $elapsedMs): array
    {
        return [
            'index' => (int) $card['index'],
            'image_url' => $card['image_url'],
            'display_title' => $card['display_title'],
            'outcome' => $outcome,
            'by_progression_id' => $by,
            'elapsed_ms' => $elapsedMs,
        ];
    }

    private function pushResolved(array &$state, array $resolved): void
    {
        $state['recent_cards'][] = $resolved;
        $state['recent_cards'] = array_slice($state['recent_cards'], -self::RECENT_CARDS);
    }

    // ---------------------------------------------------------------- helpers

    /** Validated duel state for the active player (403/409 guards). */
    private function activeStateOrFail(GameRoom $locked, PlayerProgression $player): array
    {
        $state = $this->stateOrFail($locked);
        if ($state['phase'] !== 'duel_active') {
            abort(409, 'The duel is not active.');
        }
        if ($player->id !== (int) $state['active_progression_id']) {
            abort(409, 'Not your turn');
        }

        return $state;
    }

    private function elapsedMs(array $state, Carbon $now): int
    {
        return max(0, (int) Carbon::parse($state['turn_started_at'])->diffInMilliseconds($now, false));
    }

    /** Runs under a row lock; events queued by $fn are dispatched only after the commit. */
    private function transact(int $roomId, callable $fn): void
    {
        $events = [];
        DB::transaction(function () use ($roomId, $fn, &$events) {
            $locked = GameRoom::whereKey($roomId)->lockForUpdate()->firstOrFail();
            $fn($locked, $events);
        });
        /** @var FloorMatchEvent $event */
        foreach ($events as $event) {
            event($event);
        }
    }

    private function isDue(array $state): bool
    {
        return in_array($state['phase'], ['countdown', 'duel_active'], true)
            && Carbon::now()->greaterThanOrEqualTo(Carbon::parse($state['phase_ends_at']));
    }

    /** @return array<string, mixed> */
    private function stateOrFail(GameRoom $room): array
    {
        if ($room->game_type !== self::GAME_TYPE) {
            abort(404, 'This room is not a The Floor match.');
        }

        return $room->state ?? abort(409, 'The match has not started yet.');
    }

    private function participantOrFail(GameRoom $room, PlayerProgression $player): void
    {
        if (! $room->players()->where('player_progression_id', $player->id)->exists()) {
            abort(403, 'You are not in this room.');
        }
    }

    /** @return list<int> progression ids ordered by seat */
    private function seatedIds(GameRoom $room): array
    {
        $ids = $room->players()->orderBy('seat_number')->pluck('player_progression_id')->map(fn ($id) => (int) $id)->all();
        if (count($ids) !== 2) {
            abort(409, 'A 1v1 match needs exactly two players.');
        }

        return $ids;
    }

    private function opponentOf(GameRoom $room, int $progressionId): int
    {
        [$a, $b] = $this->seatedIds($room);

        return $progressionId === $a ? $b : $a;
    }

    /** @param  array<int|string, int>  $scores */
    private function syncScores(GameRoom $room, array $scores): void
    {
        foreach ($scores as $pid => $score) {
            $room->players()->where('player_progression_id', $pid)->update(['score' => (int) $score]);
        }
    }

    /**
     * Friend lobbies earn casual XP/coins and a match record, never Elo.
     *
     * @param  array<string, mixed>  $metadata
     */
    private function recordCasualMatch(PlayerProgression $a, PlayerProgression $b, ?int $winnerId, string $key, int $scoreA, int $scoreB, array $metadata): MatchRecord
    {
        if ($existing = MatchRecord::where('idempotency_key', $key)->first()) {
            return $existing->load('participants');
        }
        $this->leagues->settlePendingFor($a);
        $this->leagues->settlePendingFor($b);

        return DB::transaction(function () use ($a, $b, $winnerId, $key, $scoreA, $scoreB, $metadata) {
            $locked = PlayerProgression::query()->whereIn('id', [$a->id, $b->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $match = MatchRecord::create([
                'idempotency_key' => $key,
                'game_type' => self::GAME_TYPE,
                'mode' => 'pvp_1v1',
                'is_ranked' => false,
                'status' => $winnerId === null ? 'draw' : 'completed',
                'winner_progression_id' => $winnerId,
                'metadata' => $metadata,
                'played_at' => Carbon::now('UTC'),
            ]);
            foreach ([[$a->id, $scoreA], [$b->id, $scoreB]] as [$id, $score]) {
                $p = $locked[$id];
                $result = $winnerId === null ? 'draw' : ($winnerId === $id ? 'win' : 'loss');
                $awarded = $this->progression->awardLocked($p, [
                    'source' => self::GAME_TYPE,
                    'won' => $result === 'win',
                    'score' => $score,
                    'rounds_played' => 1,
                    'metadata' => ['match_record_id' => $match->id, 'mode' => 'pvp_1v1'],
                ], hash('sha256', $p->id.':'.$key));
                $match->participants()->create([
                    'player_progression_id' => $p->id,
                    'result' => $result,
                    'score' => $score,
                    'elo_before' => $p->elo_rating,
                    'elo_after' => $p->elo_rating,
                    'elo_delta' => 0,
                    'xp_earned' => $awarded['xp'],
                    'coins_earned' => $awarded['coins'],
                ]);
            }

            return $match->load('participants');
        });
    }

    private function iso(Carbon $at): string
    {
        return $at->copy()->utc()->format('Y-m-d\TH:i:s.v\Z');
    }
}
