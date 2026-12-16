<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RecordMatchRequest;
use App\Services\MascotWardrobeService;
use App\Services\ProgressionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProgressionController extends Controller
{
    public function __construct(
        private readonly ProgressionService $progression,
        private readonly MascotWardrobeService $wardrobe,
    ) {}

    public function me(Request $request): JsonResponse
    {
        $p = $this->progression->forGuest($request->attributes->get('guest_uuid'));

        return response()->json(['data' => [
            ...$this->progression->snapshot($p),
            'mascot_loadout' => $this->wardrobe->compactLoadout($p),
            'recent_transactions' => $p->transactions()->latest('id')->limit(10)
                ->get(['source', 'xp_delta', 'coins_delta', 'metadata', 'created_at']),
        ]]);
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
