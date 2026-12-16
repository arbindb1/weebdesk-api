<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\LeagueTier;
use App\Http\Controllers\Controller;
use App\Models\LeagueParticipant;
use App\Models\PlayerProgression;
use App\Services\LeagueService;
use App\Services\MascotWardrobeService;
use App\Services\ProgressionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class LeagueController extends Controller
{
    public function __construct(
        private readonly LeagueService $leagues,
        private readonly ProgressionService $progression,
        private readonly MascotWardrobeService $wardrobe,
    ) {}

    public function current(Request $request): JsonResponse
    {
        $player = $this->player($request);
        $me = $this->leagues->enrollPlayer($player);
        $group = $me->group;
        $season = $me->season;

        $standings = $this->leagues->standings($group);
        // Loaded here, not in standings(): settlement does not need mascots.
        $standings->load('progression.mascotLoadouts.item');
        $zones = $this->leagues->zones($group->tier, $standings->count());

        $leaderboard = $standings->values()->map(fn (LeagueParticipant $p, int $i) => [
            'rank' => $i + 1,
            'display_name' => LeagueService::displayName($p->progression),
            'rank_tier' => $p->progression->rank_tier,
            'level' => (int) $p->progression->level,
            'weekly_xp' => $p->weekly_xp,
            'zone' => $this->leagues->zoneFor($i + 1, $p->weekly_xp, $zones),
            'is_me' => $p->id === $me->id,
            'mascot_loadout' => $this->wardrobe->compactLoadout($p->progression),
        ]);
        $mine = $leaderboard->firstWhere('is_me', true);
        $unclaimed = $this->leagues->latestUnclaimed($player);

        return response()->json(['data' => [
            'season' => [
                'week_key' => $season->week_key,
                'starts_at' => $season->starts_at->format('Y-m-d\TH:i:s\Z'),
                'ends_at' => $season->ends_at->format('Y-m-d\TH:i:s\Z'),
                'seconds_remaining' => max(0, (int) Carbon::now('UTC')->diffInSeconds($season->ends_at)),
            ],
            'tier' => LeagueTier::from($group->tier)->toArray(),
            'my_standing' => [
                'rank' => $mine['rank'],
                'weekly_xp' => $mine['weekly_xp'],
                'zone' => $mine['zone'],
                'total_members' => $standings->count(),
            ],
            'zones' => $zones,
            'leaderboard' => $leaderboard,
            'unclaimed_result' => $unclaimed ? $this->leagues->resultFor($unclaimed) : null,
        ]]);
    }

    public function claimReward(Request $request): JsonResponse
    {
        $claim = $this->leagues->claimReward($this->player($request));

        return response()->json(['data' => $claim === null
            ? ['claimed' => false]
            : ['claimed' => true, ...$claim]]);
    }

    public function history(Request $request): JsonResponse
    {
        $rows = LeagueParticipant::query()
            ->where('player_progression_id', $this->player($request)->id)
            ->whereNotNull('outcome')
            ->with(['season', 'group'])
            ->orderByDesc('league_season_id')
            ->limit(8)
            ->get();

        return response()->json(['data' => $rows->map(fn (LeagueParticipant $p) => [
            ...$this->leagues->resultFor($p),
            'weekly_xp' => $p->weekly_xp,
            'claimed' => $p->reward_claimed_at !== null,
        ])]);
    }

    private function player(Request $request): PlayerProgression
    {
        $player = $this->progression->forGuest($request->attributes->get('guest_uuid'));
        $this->leagues->settlePendingFor($player);

        return $player->refresh();
    }
}
