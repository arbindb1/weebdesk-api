<?php

namespace App\Services;

use App\Events\Multiplayer\PosterSnipe\MatchFinished;
use App\Events\Multiplayer\PosterSnipe\MatchPlayerAnswered;
use App\Events\Multiplayer\PosterSnipe\MatchRoundRevealed;
use App\Events\Multiplayer\PosterSnipe\MatchRoundStarted;
use App\Models\Anime;
use App\Models\GameRoom;
use App\Models\MatchRecord;
use App\Models\PlayerProgression;
use App\Support\AnimeTitles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Server-authoritative Poster Snipe 1v1. The whole match lives in `game_rooms.state`; clients
 * only ever see sanitized views and drive the clock by calling tick().
 */
class PosterSnipeMatchService
{
    public const GAME_TYPE = 'poster_snipe_1v1';

    public const COUNTDOWN_SECONDS = 3;

    public const DEFAULT_ROUNDS = 7;

    public const ROUND_SECONDS = 15;

    public const REVEAL_SECONDS = 3;

    private const BASE_POINTS = 500;

    private const SPEED_POINTS = 500;

    public function __construct(
        private readonly MultiplayerRoomService $rooms,
        private readonly EloRatingService $elo,
        private readonly ProgressionService $progression,
        private readonly LeagueService $leagues,
    ) {}

    /** Builds the deck and countdown. Call inside the transaction that moved the room to `countdown`. */
    public function initializeMatch(GameRoom $room): void
    {
        $total = max(5, min(10, (int) ($room->settings['rounds'] ?? self::DEFAULT_ROUNDS)));
        $playerIds = $room->players()->pluck('player_progression_id')->all();
        $now = Carbon::now();

        $room->state = [
            'phase' => 'countdown',
            'total_rounds' => $total,
            'round_duration_seconds' => self::ROUND_SECONDS,
            'reveal_duration_seconds' => self::REVEAL_SECONDS,
            'current_round' => 0,
            'phase_started_at' => $this->iso($now),
            'phase_ends_at' => $this->iso($now->copy()->addSeconds(self::COUNTDOWN_SECONDS)),
            'scores' => array_fill_keys($playerIds, 0),
            'streaks' => array_fill_keys($playerIds, 0),
            'rounds' => $this->buildDeck($total),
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

    /**
     * An answer that arrives after the deadline is not recorded: the round is resolved as a
     * timeout instead and the caller gets the resulting state.
     *
     * @return array<string, mixed>
     */
    public function submitAnswer(GameRoom $room, PlayerProgression $player, int $roundIndex, string|int $optionId): array
    {
        $this->participantOrFail($room, $player);

        $this->transact($room->id, function (GameRoom $locked, array &$events) use ($player, $roundIndex, $optionId) {
            $state = $this->stateOrFail($locked);
            if ($state['phase'] !== 'round_active') {
                abort(409, 'No round is accepting answers right now.');
            }
            if ($roundIndex !== (int) $state['current_round']) {
                abort(409, 'That round is no longer active.');
            }
            $current = $state['current_round'];
            if (isset($state['rounds'][$current]['answers'][$player->id])) {
                return; // idempotent: never double-score
            }
            if ($this->isDue($state)) {
                $this->advanceLocked($locked, $events);

                return;
            }

            $round = $state['rounds'][$current];
            $option = collect($round['options'])->first(fn ($o) => (string) $o['id'] === (string) $optionId);
            if ($option === null) {
                abort(422, 'That is not one of the options for this round.');
            }

            $durationMs = $state['round_duration_seconds'] * 1000;
            $responseMs = max(0, min($durationMs, (int) Carbon::parse($state['phase_started_at'])->diffInMilliseconds(Carbon::now(), false)));
            $correct = (string) $option['id'] === (string) $round['correct_option_id'];
            $streakBonus = 0;
            $points = 0;
            if ($correct) {
                $speed = (int) round(self::SPEED_POINTS * (1 - ($responseMs / $durationMs)));
                $newStreak = (int) ($state['streaks'][$player->id] ?? 0) + 1;
                $streakBonus = min(300, max(0, ($newStreak - 1) * 100));
                $points = self::BASE_POINTS + $speed + $streakBonus;
            }

            $state['rounds'][$current]['answers'][$player->id] = [
                'option_id' => $option['id'],
                'is_correct' => $correct,
                'response_ms' => $responseMs,
                'points_earned' => $points,
                'streak_bonus' => $streakBonus,
                'answered_at' => $this->iso(Carbon::now()),
            ];
            $locked->state = $state;
            $locked->save();

            $events[] = new MatchPlayerAnswered($locked->code, [
                'current_round' => $current,
                'progression_id' => $player->id,
                'answered_count' => count($state['rounds'][$current]['answers']),
            ]);

            if (count($state['rounds'][$current]['answers']) >= $locked->players()->count()) {
                $this->resolveCurrentRound($locked, $events);
            }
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
            if ($finished = $this->settleMatch($locked, 'forfeit', $player->id)) {
                $events[] = $finished;
            }
        });

        return $this->view($room, $player);
    }

    /** @return ?MatchFinished the event to broadcast after commit, or null if already settled */
    public function settleMatch(GameRoom $lockedRoom, string $reason, ?int $forfeiterProgressionId = null): ?MatchFinished
    {
        if ($lockedRoom->status === 'finished') {
            return null;
        }
        $state = $lockedRoom->state;
        $ids = $lockedRoom->players()->pluck('player_progression_id')->all();
        if (count($ids) !== 2) {
            abort(409, 'A 1v1 match needs exactly two players.');
        }
        [$idA, $idB] = $ids;
        $scores = $state['scores'];
        $scoreA = (int) ($scores[$idA] ?? 0);
        $scoreB = (int) ($scores[$idB] ?? 0);

        if ($reason === 'forfeit' && $forfeiterProgressionId !== null) {
            $winnerId = $forfeiterProgressionId === $idA ? $idB : $idA;
        } else {
            $winnerId = $scoreA === $scoreB ? null : ($scoreA > $scoreB ? $idA : $idB);
        }

        $key = "room:{$lockedRoom->id}:".self::GAME_TYPE;
        $a = PlayerProgression::findOrFail($idA);
        $b = PlayerProgression::findOrFail($idB);
        $metadata = ['room_code' => $lockedRoom->code, 'reason' => $reason, 'total_rounds' => $state['total_rounds'], 'scores' => [$idA => $scoreA, $idB => $scoreB]];

        $match = $lockedRoom->is_ranked
            ? $this->elo->settlePvpMatch($a, $b, $winnerId, self::GAME_TYPE, $key, $scoreA, $scoreB, $metadata)['match']
            : $this->recordCasualMatch($a, $b, $winnerId, $key, $scoreA, $scoreB, $metadata);

        $rows = $match->participants->keyBy('player_progression_id');
        $settlement = [
            'winner_progression_id' => $winnerId,
            'is_draw' => $winnerId === null,
            'reason' => $reason,
            'match_record_id' => $match->id,
            'players' => collect([$idA, $idB])->mapWithKeys(fn ($id) => [$id => [
                'score' => (int) ($scores[$id] ?? 0),
                'result' => $rows[$id]->result,
                'elo_before' => (int) $rows[$id]->elo_before,
                'elo_after' => (int) $rows[$id]->elo_after,
                'elo_delta' => (int) $rows[$id]->elo_delta,
                'xp_earned' => (int) $rows[$id]->xp_earned,
                'coins_earned' => (int) $rows[$id]->coins_earned,
            ]])->all(),
        ];

        $state['phase'] = 'finished';
        $state['phase_started_at'] = $this->iso(Carbon::now());
        $state['phase_ends_at'] = $state['phase_started_at'];
        $state['settlement'] = $settlement;
        $lockedRoom->state = $state;
        $lockedRoom->status = 'finished';
        $lockedRoom->ended_at = Carbon::now();
        $lockedRoom->save();
        $this->syncScores($lockedRoom, $scores);

        return new MatchFinished($lockedRoom->code, [
            'phase' => 'finished',
            'settlement' => $settlement,
            'scores' => $scores,
            'server_now' => $this->iso(Carbon::now()),
        ]);
    }

    // ---------------------------------------------------------------- clock

    private function advanceIfDue(GameRoom $room): void
    {
        $state = $room->state;
        if ($state === null || in_array($room->status, ['finished', 'cancelled'], true) || ! $this->isDue($state)) {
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

        switch ($state['phase']) {
            case 'countdown':
                $locked->status = 'in_progress';
                $this->startRound($locked, 0, $events);
                break;

            case 'round_active':
                $current = $state['current_round'];
                foreach ($locked->players()->pluck('player_progression_id') as $pid) {
                    if (! isset($state['rounds'][$current]['answers'][$pid])) {
                        $state['rounds'][$current]['answers'][$pid] = [
                            'option_id' => null, 'is_correct' => false, 'response_ms' => $state['round_duration_seconds'] * 1000,
                            'points_earned' => 0, 'streak_bonus' => 0, 'answered_at' => null,
                        ];
                    }
                }
                $locked->state = $state;
                $this->resolveCurrentRound($locked, $events);
                break;

            case 'round_reveal':
                if ($state['total_rounds'] > $state['current_round'] + 1) {
                    $this->startRound($locked, $state['current_round'] + 1, $events);
                } elseif ($finished = $this->settleMatch($locked, 'completed')) {
                    $events[] = $finished;
                }
                break;
        }
    }

    private function startRound(GameRoom $locked, int $index, array &$events): void
    {
        $state = $locked->state;
        $now = Carbon::now();
        $state['phase'] = 'round_active';
        $state['current_round'] = $index;
        $state['phase_started_at'] = $this->iso($now);
        $state['phase_ends_at'] = $this->iso($now->copy()->addSeconds($state['round_duration_seconds']));
        $locked->state = $state;
        $locked->save();

        $events[] = new MatchRoundStarted($locked->code, [
            'phase' => 'round_active',
            'current_round' => $index,
            'total_rounds' => $state['total_rounds'],
            'round' => $this->publicRound($state['rounds'][$index]),
            'phase_started_at' => $state['phase_started_at'],
            'phase_ends_at' => $state['phase_ends_at'],
            'server_now' => $this->iso($now),
            'scores' => $state['scores'],
            'streaks' => $state['streaks'],
        ]);
    }

    /** Applies points and streaks, flips to `round_reveal`, queues the reveal broadcast. */
    private function resolveCurrentRound(GameRoom $locked, array &$events): void
    {
        $state = $locked->state;
        $current = $state['current_round'];

        foreach ($state['rounds'][$current]['answers'] as $pid => $answer) {
            $state['scores'][$pid] = (int) ($state['scores'][$pid] ?? 0) + (int) $answer['points_earned'];
            $state['streaks'][$pid] = $answer['is_correct'] ? (int) ($state['streaks'][$pid] ?? 0) + 1 : 0;
        }
        $state['rounds'][$current]['resolved'] = true;

        $now = Carbon::now();
        $state['phase'] = 'round_reveal';
        $state['phase_started_at'] = $this->iso($now);
        $state['phase_ends_at'] = $this->iso($now->copy()->addSeconds($state['reveal_duration_seconds']));
        $locked->state = $state;
        $locked->save();
        $this->syncScores($locked, $state['scores']);

        $events[] = new MatchRoundRevealed($locked->code, $this->revealPayload($state, $now));
    }

    // ---------------------------------------------------------------- views

    /** @return array<string, mixed> */
    private function view(GameRoom $room, PlayerProgression $viewer): array
    {
        $room->refresh();
        $state = $this->stateOrFail($room);
        $phase = $state['phase'];
        $current = $state['current_round'];
        $round = $state['rounds'][$current] ?? null;

        $active = null;
        if (in_array($phase, ['round_active', 'round_reveal'], true) && $round !== null) {
            $active = $this->publicRound($round);
            $active['answers'] = $phase === 'round_active'
                ? collect($round['answers'])->map(fn ($a, $pid) => (int) $pid === $viewer->id
                    ? ['locked' => true, 'option_id' => $a['option_id']]
                    : ['locked' => true])->all()
                : $round['answers'];
        }

        return [
            'room' => $this->rooms->serializeRoom($room, $viewer),
            'phase' => $phase,
            'current_round' => $current,
            'total_rounds' => $state['total_rounds'],
            'phase_started_at' => $state['phase_started_at'],
            'phase_ends_at' => $state['phase_ends_at'],
            'server_now' => $this->iso(Carbon::now()),
            'scores' => $state['scores'],
            'streaks' => $state['streaks'],
            'active_round' => $active,
            'last_reveal' => $phase === 'round_reveal' ? $this->revealPayload($state, Carbon::now()) : null,
            'settlement' => $phase === 'finished' ? $state['settlement'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $round
     * @return array<string, mixed>
     */
    private function publicRound(array $round): array
    {
        return array_intersect_key($round, array_flip(['index', 'poster_url', 'crop_focus', 'options']));
    }

    /** @return array<string, mixed> */
    private function revealPayload(array $state, Carbon $now): array
    {
        $round = $state['rounds'][$state['current_round']];

        return [
            'phase' => 'round_reveal',
            'current_round' => $state['current_round'],
            'total_rounds' => $state['total_rounds'],
            'correct_option_id' => $round['correct_option_id'],
            'answers' => $round['answers'],
            'scores' => $state['scores'],
            'streaks' => $state['streaks'],
            'phase_ends_at' => $state['phase_ends_at'],
            'server_now' => $this->iso($now),
            'is_final_round' => $state['total_rounds'] <= $state['current_round'] + 1,
        ];
    }

    // ---------------------------------------------------------------- helpers

    /** Runs under a row lock; events queued by $fn are dispatched only after the commit. */
    private function transact(int $roomId, callable $fn): void
    {
        $events = [];
        DB::transaction(function () use ($roomId, $fn, &$events) {
            $locked = GameRoom::whereKey($roomId)->lockForUpdate()->firstOrFail();
            $fn($locked, $events);
        });
        foreach ($events as $event) {
            event($event);
        }
    }

    private function isDue(array $state): bool
    {
        return $state['phase'] !== 'finished' && Carbon::now()->greaterThanOrEqualTo(Carbon::parse($state['phase_ends_at']));
    }

    /** @return array<string, mixed> */
    private function stateOrFail(GameRoom $room): array
    {
        if ($room->game_type !== self::GAME_TYPE) {
            abort(404, 'This room is not a Poster Snipe 1v1 match.');
        }

        return $room->state ?? abort(409, 'The match has not started yet.');
    }

    private function participantOrFail(GameRoom $room, PlayerProgression $player): void
    {
        if (! $room->players()->where('player_progression_id', $player->id)->exists()) {
            abort(403, 'You are not in this room.');
        }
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

    /** @return list<array<string, mixed>> */
    private function buildDeck(int $total): array
    {
        $query = fn () => Anime::query()->select(['id', 'title', 'title_english', 'image_url'])
            ->whereNotNull('image_url')->where('image_url', '!=', '')
            ->where(function ($q) {
                foreach (PosterSnipeService::NO_IMAGE_PATTERNS as $pattern) {
                    $q->where('image_url', 'not like', $pattern);
                }
            });

        $pool = $query()->where('popularity', '>', 0)->orderBy('popularity')->orderBy('id')
            ->limit(ArcadeDeckService::POPULAR_POOL)->get();
        // Unique by the shown name, so two options never read the same.
        $shown = fn (Anime $a) => mb_strtolower(AnimeTitles::display($a));
        if ($pool->unique($shown)->count() < max($total, 4)) {
            $pool = $query()->orderBy('id')->limit(ArcadeDeckService::POPULAR_POOL)->get();
        }
        $pool = $pool->unique($shown)->values();
        if ($pool->count() < max($total, 4)) {
            abort(503, 'Not enough anime posters are available to start a Poster Snipe match.');
        }

        return $pool->shuffle()->take($total)->values()->map(function (Anime $anime, int $i) use ($pool) {
            $options = $pool->where('id', '!=', $anime->id)->shuffle()->take(3)->push($anime)->shuffle()->values()
                ->map(fn (Anime $o) => [
                    'id' => $o->id,
                    'title' => AnimeTitles::display($o),
                    'display_title' => AnimeTitles::display($o),
                    ...array_diff_key(AnimeTitles::for($o), ['title_japanese' => true]),
                ])->all();

            return [
                'index' => $i,
                'anime_id' => $anime->id,
                'poster_url' => $anime->image_url,
                'crop_focus' => [
                    'x' => round(random_int(250, 750) / 1000, 3),
                    'y' => round(random_int(200, 700) / 1000, 3),
                ],
                'options' => $options,
                'correct_option_id' => $anime->id,
                'answers' => [],
                'resolved' => false,
            ];
        })->all();
    }

    private function iso(Carbon $at): string
    {
        return $at->copy()->utc()->format('Y-m-d\TH:i:s.v\Z');
    }
}
