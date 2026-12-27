<?php

namespace App\Services;

use App\Models\MatchRecord;
use App\Models\PlayerProgression;
use App\Models\XpTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ProgressionService
{
    public const MAX_MATCH_XP = 150;

    public const MAX_MATCH_COINS = 50;

    /** Opinion games: they count for history and the streak, never for levelling. */
    public const NON_XP_SOURCES = ['would_you_rather', 'keep_bench_cut'];

    public function __construct(private readonly LeagueService $leagues) {}

    private const RANKS = [
        50 => 'Monarch', 35 => 'S-Rank', 25 => 'A-Rank',
        17 => 'B-Rank', 10 => 'C-Rank', 5 => 'D-Rank', 1 => 'E-Rank',
    ];

    /** XP needed to go from level $level to $level + 1. */
    public static function xpForLevel(int $level): int
    {
        return 100 + ($level - 1) * 50;
    }

    /** @return array{level:int, current_level_xp:int, next_level_xp:int, progress_percent:float} */
    public static function levelFor(int $xp): array
    {
        $level = 1;
        while ($xp >= ($need = self::xpForLevel($level))) {
            $xp -= $need;
            $level++;
        }

        return [
            'level' => $level,
            'current_level_xp' => $xp,
            'next_level_xp' => $need,
            'progress_percent' => round($xp / $need * 100, 1),
        ];
    }

    public static function rankFor(int $level): string
    {
        foreach (self::RANKS as $min => $rank) {
            if ($level >= $min) {
                return $rank;
            }
        }

        return 'E-Rank';
    }

    /** @return array{xp:int, coins:int} Server-side match reward, capped. */
    public static function matchReward(bool $won, int $score, int $rounds): array
    {
        $xp = 25 + ($won ? 20 : 0) + min(intdiv($score, 50), 40) + min(($rounds - 1) * 2, 20);
        $coins = 5 + ($won ? 5 : 0) + min(intdiv($score, 500), 10) + min(intdiv($rounds, 5), 5);

        return [
            'xp' => min($xp, self::MAX_MATCH_XP),
            'coins' => min($coins, self::MAX_MATCH_COINS),
        ];
    }

    public function forGuest(string $guestUuid): PlayerProgression
    {
        return PlayerProgression::firstOrCreate(['guest_uuid' => $guestUuid])->refresh();
    }

    /** @return array<string, int> Card tier => level needed to equip it, lowest first. */
    public static function licenseTiers(): array
    {
        return array_reverse(array_flip(self::RANKS), true);
    }

    /** Stored streak while it can still be extended (played today or yesterday, UTC), else 0. */
    public static function liveStreak(PlayerProgression $p): int
    {
        $yesterday = Carbon::now('UTC')->subDay()->toDateString();

        return $p->last_played_date?->toDateString() >= $yesterday ? (int) $p->current_streak : 0;
    }

    /** @return list<string> Sources finished since 00:00 UTC, for the daily tick marks. */
    public function playedToday(PlayerProgression $p): array
    {
        return $p->transactions()
            ->where('created_at', '>=', Carbon::now('UTC')->startOfDay())
            ->distinct()->orderBy('source')->pluck('source')->all();
    }

    /**
     * A finished play that pays nothing (a server-side vote): keeps the streak and
     * today's tick. Recorded once per source per UTC day.
     */
    public function markPlayed(string $guestUuid, string $source): void
    {
        $base = $this->forGuest($guestUuid);
        $key = 'pv:'.hash('sha256', $base->id.':'.$source.':'.Carbon::now('UTC')->toDateString());

        DB::transaction(function () use ($base, $source, $key) {
            $p = PlayerProgression::query()->lockForUpdate()->findOrFail($base->id);

            if (XpTransaction::where('idempotency_key', $key)->exists()) {
                return;
            }

            $this->advanceStreak($p);
            $p->save();
            $p->transactions()->create([
                'source' => $source,
                'xp_delta' => 0,
                'coins_delta' => 0,
                'idempotency_key' => $key,
            ]);
        });
    }

    private function advanceStreak(PlayerProgression $p): void
    {
        $today = Carbon::now('UTC')->toDateString();
        $last = $p->last_played_date?->toDateString();

        if ($last === $today) {
            return;
        }

        $p->current_streak = $last === Carbon::now('UTC')->subDay()->toDateString() ? $p->current_streak + 1 : 1;
        $p->longest_streak = max($p->longest_streak, $p->current_streak);
        $p->last_played_date = $today;
    }

    /** @return array<string, int|float|string> */
    public function snapshot(PlayerProgression $p): array
    {
        return [
            'xp' => (int) $p->xp,
            ...self::levelFor((int) $p->xp),
            'coins' => $p->coins,
            'rank_tier' => $p->rank_tier,
            'elo_rating' => $p->elo_rating,
            'current_streak' => self::liveStreak($p),
            'longest_streak' => $p->longest_streak,
            'games_played' => $p->games_played,
            'games_won' => $p->games_won,
            'peak_elo' => (int) $p->peak_elo,
            'ranked_matches_played' => (int) $p->ranked_matches_played,
            'ranked_wins' => (int) $p->ranked_wins,
            'elo_bracket' => app(EloRatingService::class)->bracketForElo((int) $p->elo_rating),
        ];
    }

    /**
     * @param  array{source:string, won:bool, score:int, rounds_played:int, idempotency_key:string, metadata:?array}  $match
     * @return array{duplicate:bool, awarded:?array<string, mixed>, progression:array<string, mixed>}
     */
    public function recordMatch(string $guestUuid, array $match): array
    {
        $base = $this->forGuest($guestUuid);
        // Keys are client-chosen: scope them per player, then hash to fit the column.
        $key = hash('sha256', $base->id.':'.$match['idempotency_key']);

        $this->leagues->settlePendingFor($base);

        return DB::transaction(function () use ($base, $match, $key) {
            $p = PlayerProgression::query()->lockForUpdate()->findOrFail($base->id);

            if (XpTransaction::where('idempotency_key', $key)->exists()) {
                return ['duplicate' => true, 'awarded' => null, 'progression' => $this->snapshot($p)];
            }

            $awarded = $this->awardLocked($p, $match, $key);
            $this->logSoloOrPartyMatch($p, $match, $key, $awarded);

            return [
                'duplicate' => false,
                'awarded' => $awarded['summary'],
                'progression' => $this->snapshot($p),
            ];
        });
    }

    /**
     * Applies XP/coins/streak/level to a row-locked progression and logs the xp
     * transaction. Must run inside a transaction.
     *
     * @param  array{source:string, won:bool, score:int, rounds_played:int, metadata?:?array}  $match
     * @return array{xp:int, coins:int, summary:array<string, mixed>}
     */
    public function awardLocked(PlayerProgression $p, array $match, string $key): array
    {
        $reward = self::matchReward($match['won'], $match['score'], $match['rounds_played']);
        $streakXp = $streakCoins = 0;
        $earnsXp = ! in_array($match['source'], self::NON_XP_SOURCES, true);

        // The daily bonus goes to the first XP-earning match of the day, even if a
        // non-XP game already moved the streak.
        $bonusDue = $earnsXp && ($p->last_played_date?->toDateString() !== Carbon::now('UTC')->toDateString()
            || ! $p->transactions()->where('xp_delta', '>', 0)
                ->where('created_at', '>=', Carbon::now('UTC')->startOfDay())->exists());

        $this->advanceStreak($p);

        if ($bonusDue) {
            $streakXp = $p->current_streak > 1 ? min(25 + $p->current_streak * 5, 100) : 25;
            $streakCoins = 10;
        }

        $xp = $earnsXp ? $reward['xp'] + $streakXp : 0;
        $coins = $reward['coins'] + $streakCoins;
        $prevLevel = $p->level;
        $prevRank = $p->rank_tier;

        $p->xp += $xp;
        $p->coins += $coins;
        $p->level = self::levelFor((int) $p->xp)['level'];
        $p->rank_tier = self::rankFor($p->level);
        $p->games_played++;
        $p->games_won += $match['won'] ? 1 : 0;
        $p->save();

        $p->transactions()->create([
            'source' => $match['source'],
            'xp_delta' => $xp,
            'coins_delta' => $coins,
            'idempotency_key' => $key,
            'metadata' => ($match['metadata'] ?? []) + [
                'won' => $match['won'],
                'score' => $match['score'],
                'rounds_played' => $match['rounds_played'],
                'streak_bonus_xp' => $streakXp,
            ],
        ]);

        $this->leagues->addWeeklyXp($p, $xp);

        return [
            'xp' => $xp,
            'coins' => $coins,
            'summary' => [
                'xp' => $xp,
                'coins' => $coins,
                'streak_bonus_xp' => $streakXp,
                'leveled_up' => $p->level > $prevLevel,
                'previous_level' => $prevLevel,
                'new_level' => $p->level,
                'ranked_up' => $p->rank_tier !== $prevRank,
                'new_rank' => $p->rank_tier,
            ],
        ];
    }

    private const PARTY_SOURCES = ['pass_the_bomb', 'forehead_charades', 'weeb_feud'];

    /** @param  array{xp:int, coins:int}  $awarded */
    private function logSoloOrPartyMatch(PlayerProgression $p, array $match, string $key, array $awarded): void
    {
        $record = MatchRecord::create([
            'idempotency_key' => $key,
            'game_type' => $match['source'],
            'mode' => in_array($match['source'], self::PARTY_SOURCES, true) ? 'party' : 'solo',
            'is_ranked' => false,
            'status' => 'completed',
            'metadata' => $match['metadata'] ?? null,
            'played_at' => Carbon::now('UTC'),
        ]);
        $record->participants()->create([
            'player_progression_id' => $p->id,
            'result' => $match['won'] ? 'win' : 'loss',
            'score' => $match['score'],
            'elo_before' => $p->elo_rating,
            'elo_after' => $p->elo_rating,
            'elo_delta' => 0,
            'xp_earned' => $awarded['xp'],
            'coins_earned' => $awarded['coins'],
        ]);
    }
}
