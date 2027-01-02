<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RecordMatchRequest;
use App\Http\Requests\UpdateLicenseTierRequest;
use App\Services\DailyQuestService;
use App\Services\MascotWardrobeService;
use App\Services\ProgressionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProgressionController extends Controller
{
    public function __construct(
        private readonly ProgressionService $progression,
        private readonly MascotWardrobeService $wardrobe,
        private readonly DailyQuestService $quests,
    ) {}

    public function me(Request $request): JsonResponse
    {
        $p = $this->progression->forGuest($request->attributes->get('guest_uuid'));

        return response()->json(['data' => [
            ...$this->progression->snapshot($p),
            'played_today' => $this->progression->playedToday($p),
            'daily_quests' => $this->quests->board($p),
            'license_tier' => $p->license_tier ?? $p->rank_tier,
            'license_tiers' => ProgressionService::licenseTiers(),
            'mascot_loadout' => $this->wardrobe->compactLoadout($p),
            'recent_transactions' => $p->transactions()->latest('id')->limit(10)
                ->get(['source', 'xp_delta', 'coins_delta', 'metadata', 'created_at']),
        ]]);
    }

    /** Pays out one finished daily quest, or the all-clear bonus (`all_clear`). */
    public function claimQuest(Request $request, string $key): JsonResponse
    {
        $player = $this->progression->forGuest($request->attributes->get('guest_uuid'));

        return response()->json(['data' => $this->quests->claim($player, $key)]);
    }

    /** Equips a Guild License card finish, up to the highest one the level has unlocked. */
    public function updateLicenseTier(UpdateLicenseTierRequest $request): JsonResponse
    {
        $p = $this->progression->forGuest($request->attributes->get('guest_uuid'));
        $tier = $request->validated('tier');
        $required = ProgressionService::licenseTiers()[$tier];
        $level = ProgressionService::levelFor((int) $p->xp)['level'];

        if ($level < $required) {
            return response()->json([
                'message' => "Reach level {$required} to equip the {$tier} license card.",
                'required_level' => $required,
                'current_level' => $level,
            ], 403);
        }

        $p->update(['license_tier' => $tier]);

        return response()->json(['data' => ['license_tier' => $tier]]);
    }

    public function recordMatch(RecordMatchRequest $request): JsonResponse
    {
        $result = $this->progression->recordMatch($request->attributes->get('guest_uuid'), [
            'source' => $request->string('source')->toString(),
            'won' => $request->boolean('won'),
            'score' => $request->integer('score', 0),
            'rounds_played' => $request->integer('rounds_played', 1),
            'idempotency_key' => $request->string('idempotency_key')->toString(),
            'metadata' => $request->input('metadata'),
        ]);

        return response()->json(['data' => $result]);
    }
}
