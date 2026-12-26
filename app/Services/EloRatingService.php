<?php

namespace App\Services;

use App\Models\MatchRecord;
use App\Models\PlayerProgression;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class EloRatingService
{
    public const FLOOR = 100;

    public const PROVISIONAL_MATCHES = 15;

    private const BRACKETS = [
        ['key' => 'novice', 'name' => 'Guild Novice', 'min_elo' => 0],
        ['key' => 'shinobi', 'name' => 'Shinobi', 'min_elo' => 1050],
        ['key' => 'captain', 'name' => 'Squad Captain', 'min_elo' => 1200],
        ['key' => 'pillar', 'name' => 'Hashira Pillar', 'min_elo' => 1400],
        ['key' => 'yonko', 'name' => 'Emperor', 'min_elo' => 1600],
        ['key' => 'sovereign', 'name' => 'Shadow Sovereign', 'min_elo' => 1800],
    ];

    public function __construct(
        private readonly ProgressionService $progression,
        private readonly LeagueService $leagues,
    ) {}

    public static function expectedScore(int $playerRating, int $opponentRating): float
    {
        return 1 / (1 + pow(10, ($opponentRating - $playerRating) / 400));
    }

    public static function kFactor(int $rating, int $rankedMatchesPlayed): int
    {
        if ($rankedMatchesPlayed < self::PROVISIONAL_MATCHES) {
            return 40;
        }

        return $rating >= 2000 ? 16 : 24;
    }

    /**
     * @param  float  $scoreA  1.0 win, 0.5 draw, 0.0 loss (for player A)
     * @return array{rating_a_after:int, delta_a:int, rating_b_after:int, delta_b:int}
     */
    public function calculateHeadToHead(int $ratingA, int $ratingB, float $scoreA, int $matchesA, int $matchesB): array
    {
        $afterA = max(self::FLOOR, (int) round($ratingA + self::kFactor($ratingA, $matchesA) * ($scoreA - self::expectedScore($ratingA, $ratingB))));
        $afterB = max(self::FLOOR, (int) round($ratingB + self::kFactor($ratingB, $matchesB) * ((1 - $scoreA) - self::expectedScore($ratingB, $ratingA))));

        return [
            'rating_a_after' => $afterA,
            'delta_a' => $afterA - $ratingA,
            'rating_b_after' => $afterB,
            'delta_b' => $afterB - $ratingB,
        ];
    }

    /** @return array{key:string, name:string, min_elo:int, next_elo:?int} */
    public function bracketForElo(int $elo): array
    {
        $index = 0;
        foreach (self::BRACKETS as $i => $bracket) {
            if ($elo >= $bracket['min_elo']) {
                $index = $i;
            }
        }

        return [...self::BRACKETS[$index], 'next_elo' => self::BRACKETS[$index + 1]['min_elo'] ?? null];
    }

    /**
     * Settle a ranked 1v1 atomically. Callable from Reverb game rooms.
     *
     * @param  ?int  $winnerId  progression id of the winner, or null for a draw
     * @return array{duplicate:bool, match:MatchRecord}
     */
    public function settlePvpMatch(
        PlayerProgression $playerA,
        PlayerProgression $playerB,
        ?int $winnerId,
        string $gameType,
        string $idempotencyKey,
        int $scoreA = 0,
        int $scoreB = 0,
        array $metadata = [],
    ): array {
        if ($playerA->id === $playerB->id) {
            throw new InvalidArgumentException('A player cannot play ranked against themselves.');
        }
        if ($winnerId !== null && ! in_array($winnerId, [$playerA->id, $playerB->id], true)) {
            throw new InvalidArgumentException('Winner must be one of the two players.');
        }

        $this->leagues->settlePendingFor($playerA);
        $this->leagues->settlePendingFor($playerB);

        return DB::transaction(function () use ($playerA, $playerB, $winnerId, $gameType, $idempotencyKey, $scoreA, $scoreB, $metadata) {
            if ($existing = MatchRecord::where('idempotency_key', $idempotencyKey)->first()) {
                return ['duplicate' => true, 'match' => $existing->load('participants')];
            }

            // Deterministic lock order prevents deadlocks between concurrent settlements.
            $locked = PlayerProgression::query()
                ->whereIn('id', [$playerA->id, $playerB->id])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $a = $locked[$playerA->id];
            $b = $locked[$playerB->id];

            $scoreForA = $winnerId === null ? 0.5 : ($winnerId === $a->id ? 1.0 : 0.0);
            $elo = $this->calculateHeadToHead(
                (int) $a->elo_rating, (int) $b->elo_rating, $scoreForA,
                (int) $a->ranked_matches_played, (int) $b->ranked_matches_played,
            );

            $match = MatchRecord::create([
                'idempotency_key' => $idempotencyKey,
                'game_type' => $gameType,
                'mode' => 'pvp_1v1',
                'is_ranked' => true,
                'status' => $winnerId === null ? 'draw' : 'completed',
                'winner_progression_id' => $winnerId,
                'metadata' => $metadata ?: null,
                'played_at' => Carbon::now('UTC'),
            ]);

            $sides = [
                [$a, $scoreA, $scoreForA, $elo['rating_a_after'], $elo['delta_a']],
                [$b, $scoreB, 1 - $scoreForA, $elo['rating_b_after'], $elo['delta_b']],
            ];
            foreach ($sides as [$p, $score, $outcome, $after, $delta]) {
                $result = $outcome === 1.0 ? 'win' : ($outcome === 0.0 ? 'loss' : 'draw');
                $before = (int) $p->elo_rating;

                $awarded = $this->progression->awardLocked($p, [
                    'source' => $gameType,
                    'won' => $result === 'win',
                    'score' => $score,
                    'rounds_played' => 1,
                    'metadata' => ['match_record_id' => $match->id, 'mode' => 'pvp_1v1'],
                ], hash('sha256', $p->id.':'.$idempotencyKey));

                $p->elo_rating = $after;
                $p->peak_elo = max((int) $p->peak_elo, $after);
                $p->ranked_matches_played++;
                $p->ranked_wins += $result === 'win' ? 1 : 0;
                $p->save();

                $match->participants()->create([
                    'player_progression_id' => $p->id,
                    'result' => $result,
                    'score' => $score,
                    'elo_before' => $before,
                    'elo_after' => $after,
                    'elo_delta' => $delta,
                    'xp_earned' => $awarded['xp'],
                    'coins_earned' => $awarded['coins'],
                ]);
            }

            $playerA->refresh();
            $playerB->refresh();

            return ['duplicate' => false, 'match' => $match->load('participants')];
        });
    }
}
