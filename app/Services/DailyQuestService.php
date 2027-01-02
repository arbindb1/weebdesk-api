<?php

namespace App\Services;

use App\Models\DailyQuestClaim;
use App\Models\PlayerProgression;
use App\Models\XpTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Three quests a day, the same for everyone, plus a bonus for clearing all three.
 * Progress is read from today's xp_transactions, so no game has to report to quests.
 */
class DailyQuestService
{
    public const ALL_CLEAR = 'all_clear';

    public const ALL_CLEAR_COINS = 40;

    /** One quest is taken from each list per day. `source` lets the app link to the game. */
    private const SLOTS = [
        [
            ['key' => 'play_3', 'title' => 'Finish 3 games', 'metric' => 'plays', 'target' => 3, 'coins' => 15],
            ['key' => 'variety_2', 'title' => 'Play 2 different games', 'metric' => 'variety', 'target' => 2, 'coins' => 15],
        ],
        [
            ['key' => 'poster_snipe', 'title' => 'Finish today\'s Poster Snipe', 'metric' => 'source', 'source' => 'poster_snipe', 'target' => 1, 'coins' => 20],
            ['key' => 'guild_gatekeeper', 'title' => 'Work a Guild Gatekeeper shift', 'metric' => 'source', 'source' => 'guild_gatekeeper', 'target' => 1, 'coins' => 20],
            ['key' => 'anime_blitz', 'title' => 'Play 2 runs of 4-Button Blitz', 'metric' => 'source', 'source' => 'anime_blitz', 'target' => 2, 'coins' => 20],
            ['key' => 'blind_rank', 'title' => 'Lock in a Blind Rank 5', 'metric' => 'source', 'source' => 'blind_rank', 'target' => 1, 'coins' => 20],
            ['key' => 'seal_clash', 'title' => 'Fight a run of Seal Clash', 'metric' => 'source', 'source' => 'seal_clash', 'target' => 1, 'coins' => 20],
        ],
        [
            ['key' => 'earn_xp_150', 'title' => 'Earn 150 XP', 'metric' => 'xp', 'target' => 150, 'coins' => 30],
            ['key' => 'blitz_streak_5', 'title' => 'Get 5 in a row in 4-Button Blitz', 'metric' => 'best_score', 'source' => 'anime_blitz', 'unit' => 100, 'target' => 5, 'coins' => 30],
            ['key' => 'win_2', 'title' => 'Win 2 games', 'metric' => 'wins', 'target' => 2, 'coins' => 30],
        ],
    ];

    /** @return list<array<string, mixed>> */
    public static function questsFor(Carbon $day): array
    {
        $n = intdiv($day->copy()->utc()->startOfDay()->getTimestamp(), 86400);

        return array_map(fn (array $slot): array => $slot[$n % count($slot)], self::SLOTS);
    }

    /** @return array<string, mixed> */
    public function board(PlayerProgression $player): array
    {
        $now = Carbon::now('UTC');
        $claimed = $this->claimedToday($player, $now);
        $quests = $this->withProgress($player, $now)->map(fn (array $q): array => [
            'key' => $q['key'],
            'title' => $q['title'],
            'source' => $q['source'] ?? null,
            'target' => $q['target'],
            'progress' => $q['progress'],
            'coins' => $q['coins'],
            'completed' => $q['progress'] >= $q['target'],
            'claimed' => in_array($q['key'], $claimed, true),
        ]);

        return [
            'date' => $now->toDateString(),
            'resets_at' => $now->copy()->addDay()->startOfDay()->format('Y-m-d\TH:i:s\Z'),
            'quests' => $quests->all(),
            'all_clear' => [
                'coins' => self::ALL_CLEAR_COINS,
                'completed' => $quests->every('completed', true),
                'claimed' => in_array(self::ALL_CLEAR, $claimed, true),
            ],
        ];
    }

    /**
     * Pays a finished quest once. Claiming again changes nothing.
     *
     * @return array{claimed:bool, coins_awarded:int, coins:int, daily_quests:array<string, mixed>}
     */
    public function claim(PlayerProgression $player, string $key): array
    {
        return DB::transaction(function () use ($player, $key): array {
            $p = PlayerProgression::query()->lockForUpdate()->findOrFail($player->id);
            $board = $this->board($p);
            $quest = $key === self::ALL_CLEAR
                ? $board['all_clear']
                : collect($board['quests'])->firstWhere('key', $key);

            abort_if($quest === null, 409, 'That quest has expired. Check today\'s list.');
            abort_if(! $quest['completed'], 409, 'That quest is not finished yet.');

            $pays = ! $quest['claimed'];
            if ($pays) {
                DailyQuestClaim::create([
                    'player_progression_id' => $p->id,
                    'quest_date' => $board['date'],
                    'quest_key' => $key,
                    'coins' => $quest['coins'],
                ]);
                $p->increment('coins', $quest['coins']);
            }

            return [
                'claimed' => $pays,
                'coins_awarded' => $pays ? $quest['coins'] : 0,
                'coins' => (int) $p->coins,
                'daily_quests' => $pays ? $this->board($p) : $board,
            ];
        });
    }

    /** @return list<string> */
    private function claimedToday(PlayerProgression $player, Carbon $now): array
    {
        return DailyQuestClaim::query()
            ->where('player_progression_id', $player->id)
            ->whereDate('quest_date', $now->toDateString())
            ->pluck('quest_key')->all();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function withProgress(PlayerProgression $player, Carbon $now): Collection
    {
        $today = $player->transactions()
            ->where('created_at', '>=', $now->copy()->startOfDay())
            ->get(['source', 'xp_delta', 'metadata']);

        return collect(self::questsFor($now))->map(function (array $q) use ($today): array {
            $rows = isset($q['source']) ? $today->where('source', $q['source']) : $today;

            $value = match ($q['metric']) {
                'plays', 'source' => $rows->count(),
                'variety' => $rows->pluck('source')->unique()->count(),
                'xp' => (int) $rows->sum('xp_delta'),
                'wins' => $rows->filter(fn (XpTransaction $t): bool => ($t->metadata['won'] ?? false) === true)->count(),
                'best_score' => intdiv((int) $rows->max(fn (XpTransaction $t): int => (int) ($t->metadata['score'] ?? 0)), $q['unit']),
            };

            return $q + ['progress' => min($value, $q['target'])];
        });
    }
}
