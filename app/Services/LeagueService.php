<?php

namespace App\Services;

use App\Enums\LeagueTier;
use App\Models\LeagueGroup;
use App\Models\LeagueParticipant;
use App\Models\LeagueSeason;
use App\Models\PlayerProgression;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Weekly XP leagues: cohorts of up to 30 players per tier, settled after each ISO week (UTC). */
class LeagueService
{
    public const GROUP_SIZE = 30;

    public const PROMOTION_SLOTS = 5;

    public const DEMOTION_SLOTS = 5;

    private const SMALL_GROUP = 8;

    private const DEMOTION_MIN_MEMBERS = 10;

    private const RANK_REWARDS = [1 => 200, 2 => 150, 3 => 100];

    public function getOrCreateActiveSeason(): LeagueSeason
    {
        $now = Carbon::now('UTC');

        return LeagueSeason::firstOrCreate(['week_key' => $now->format('o-\WW')], [
            'starts_at' => $now->copy()->startOfWeek(Carbon::MONDAY),
            'ends_at' => $now->copy()->endOfWeek(Carbon::SUNDAY)->startOfSecond(),
            'status' => 'active',
        ]);
    }

    /** The player's seat in this week's league, taking one if they have none. */
    public function enrollPlayer(PlayerProgression $progression): LeagueParticipant
    {
        return DB::transaction(function () use ($progression) {
            // Row lock: two requests from one player cannot both enrol.
            $player = PlayerProgression::query()->lockForUpdate()->findOrFail($progression->id);
            $season = $this->getOrCreateActiveSeason();
            $seat = ['league_season_id' => $season->id, 'player_progression_id' => $player->id];

            if ($existing = LeagueParticipant::where($seat)->first()) {
                return $existing;
            }

            // Serialises new seats for the week, so parallel joins do not each open a new cohort.
            LeagueSeason::query()->lockForUpdate()->findOrFail($season->id);

            $group = LeagueGroup::query()
                ->where('league_season_id', $season->id)
                ->where('tier', $player->league_tier)
                ->where('member_count', '<', self::GROUP_SIZE)
                ->orderBy('id')
                ->lockForUpdate()
                ->first()
                ?? LeagueGroup::create(['league_season_id' => $season->id, 'tier' => $player->league_tier, 'member_count' => 0]);

            $participant = LeagueParticipant::create($seat + [
                'league_group_id' => $group->id,
                'weekly_xp' => 0,
                'joined_at' => Carbon::now('UTC'),
            ]);
            $group->increment('member_count');

            return $participant;
        });
    }

    public function addWeeklyXp(PlayerProgression $progression, int $xpDelta): void
    {
        if ($xpDelta > 0) {
            $this->enrollPlayer($progression)->increment('weekly_xp', $xpDelta);
        }
    }

    /** @return Collection<int, LeagueParticipant> cohort in standing order */
    public function standings(LeagueGroup $group): Collection
    {
        return $group->participants()
            ->with('progression')
            ->orderByDesc('weekly_xp')->orderBy('joined_at')->orderBy('id')
            ->get();
    }

    /** @return array{promotion_cutoff_rank:?int, demotion_start_rank:?int} */
    public function zones(int $tier, int $members): array
    {
        $slots = $members < self::SMALL_GROUP ? (int) ceil($members * 0.3) : self::PROMOTION_SLOTS;

        return [
            'promotion_cutoff_rank' => $tier < LeagueTier::Monarch->value && $slots > 0 ? $slots : null,
            'demotion_start_rank' => $tier > LeagueTier::Bronze->value && $members >= self::DEMOTION_MIN_MEMBERS
                ? $members - self::DEMOTION_SLOTS + 1
                : null,
        ];
    }

    /** @param array{promotion_cutoff_rank:?int, demotion_start_rank:?int} $zones */
    public function zoneFor(int $rank, int $weeklyXp, array $zones): string
    {
        if ($zones['promotion_cutoff_rank'] !== null && $rank <= $zones['promotion_cutoff_rank'] && $weeklyXp > 0) {
            return 'promotion';
        }

        if ($zones['demotion_start_rank'] !== null && $rank >= $zones['demotion_start_rank']) {
            return 'demotion';
        }

        return 'safe';
    }

    /**
     * Settle the player's own finished cohort before they are seated again, so a match played
     * between Monday 00:00 and the hourly command still lands in the right tier.
     * Call outside any transaction.
     */
    public function settlePendingFor(PlayerProgression $progression): void
    {
        LeagueParticipant::query()
            ->where('player_progression_id', $progression->id)
            ->whereNull('outcome')
            ->whereHas('season', fn ($q) => $q->where('ends_at', '<', Carbon::now('UTC')))
            ->with('group')
            ->orderBy('league_season_id')
            ->get()
            ->each(fn (LeagueParticipant $p) => $this->settleGroup($p->group));
    }

    /** Idempotent. @return array{seasons:int, groups:int} */
    public function settleExpiredSeasons(): array
    {
        $counts = ['seasons' => 0, 'groups' => 0];

        $seasons = LeagueSeason::query()
            ->where('status', 'active')
            ->where('ends_at', '<', Carbon::now('UTC'))
            ->orderBy('ends_at')
            ->get();

        foreach ($seasons as $season) {
            foreach ($season->groups()->orderBy('id')->get() as $group) {
                $counts['groups'] += (int) $this->settleGroup($group);
            }

            $counts['seasons'] += LeagueSeason::query()
                ->whereKey($season->id)
                ->where('status', 'active')
                ->update(['status' => 'settled', 'settled_at' => Carbon::now('UTC')]);
        }

        return $counts;
    }

    /** @return bool false when the group was already settled */
    private function settleGroup(LeagueGroup $group): bool
    {
        return DB::transaction(function () use ($group) {
            LeagueSeason::query()->lockForUpdate()->findOrFail($group->league_season_id);

            $standings = $this->standings($group);

            if ($standings->whereNull('outcome')->isEmpty()) {
                return false;
            }

            $zones = $this->zones($group->tier, $standings->count());
            $tier = LeagueTier::from($group->tier);
            $moves = [];

            foreach ($standings as $index => $participant) {
                $rank = $index + 1;
                [$outcome, $step] = match ($this->zoneFor($rank, $participant->weekly_xp, $zones)) {
                    'promotion' => ['promoted', 1],
                    'demotion' => ['demoted', -1],
                    default => ['stayed', 0],
                };

                $participant->update([
                    'final_rank' => $rank,
                    'outcome' => $outcome,
                    'reward_coins' => $this->rewardFor($rank, $outcome, $participant->weekly_xp),
                ]);

                if ($step !== 0) {
                    $moves[$participant->player_progression_id] = $tier->shift($step)->value;
                }
            }

            ksort($moves); // fixed lock order across groups

            foreach ($moves as $progressionId => $newTier) {
                PlayerProgression::whereKey($progressionId)->update(['league_tier' => $newTier]);
            }

            return true;
        });
    }

    /** A week with no XP earns nothing, so just opening the screen cannot farm the rank prizes. */
    private function rewardFor(int $rank, string $outcome, int $weeklyXp): int
    {
        if ($weeklyXp === 0) {
            return 0;
        }

        return self::RANK_REWARDS[$rank] ?? match (true) {
            $outcome === 'promoted' => 50,
            $outcome === 'stayed' && $weeklyXp >= 100 => 25,
            default => 0,
        };
    }

    /** The newest settled result still waiting to be claimed. */
    public function latestUnclaimed(PlayerProgression $progression): ?LeagueParticipant
    {
        return LeagueParticipant::query()
            ->where('player_progression_id', $progression->id)
            ->whereNotNull('outcome')
            ->whereNull('reward_claimed_at')
            ->orderByDesc('league_season_id')
            ->first();
    }

    /** @return array<string, int|string> */
    public function resultFor(LeagueParticipant $p): array
    {
        $tier = LeagueTier::from($p->group->tier);
        $step = ['promoted' => 1, 'demoted' => -1][$p->outcome] ?? 0;

        return [
            'participant_id' => $p->id,
            'week_key' => $p->season->week_key,
            'previous_tier' => $tier->value,
            'new_tier' => $tier->shift($step)->value,
            'final_rank' => $p->final_rank,
            'outcome' => $p->outcome,
            'reward_coins' => $p->reward_coins,
        ];
    }

    /** @return array{coins:int, league_tier:int, result:array<string, int|string>}|null */
    public function claimReward(PlayerProgression $progression): ?array
    {
        return DB::transaction(function () use ($progression) {
            $player = PlayerProgression::query()->lockForUpdate()->findOrFail($progression->id);
            $participant = $this->latestUnclaimed($player);

            if ($participant === null) {
                return null;
            }

            $participant->update(['reward_claimed_at' => Carbon::now('UTC')]);
            $player->increment('coins', $participant->reward_coins);

            return [
                'coins' => (int) $player->coins,
                'league_tier' => (int) $player->league_tier,
                'result' => $this->resultFor($participant),
            ];
        });
    }

    /** Guests have no profile name, and their UUID is their credential, so only a hash is shown. */
    public static function displayName(PlayerProgression $p): string
    {
        return 'Otaku-'.strtoupper(substr(hash('sha256', 'league:'.$p->guest_uuid), 0, 6));
    }
}
