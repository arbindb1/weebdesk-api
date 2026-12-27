<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PassAndPlay\CompletePartyRequest;
use App\Http\Requests\PassAndPlay\PassAndPlayRequest;
use App\Services\PassAndPlayService;
use Illuminate\Http\JsonResponse;

/** Unified Pass & Play party-deck API (the older bomb/charades/weeb-feud routes stay as they are). */
class PassAndPlayController extends Controller
{
    public function __construct(private readonly PassAndPlayService $party) {}

    public function decks(): JsonResponse
    {
        return response()->json($this->party->catalog());
    }

    public function foreheadCharades(PassAndPlayRequest $request): JsonResponse
    {
        $category = $request->input('category') ?? 'mixed_all';
        $cards = $this->party->charadesDeck($category, $request->clamped('count', 25, 10, 40));

        return response()->json(['category' => $category, 'total' => count($cards), 'cards' => $cards]);
    }

    public function passTheBomb(PassAndPlayRequest $request): JsonResponse
    {
        return response()->json($this->party->bombPrompts(
            $request->input('pack') ?? 'classic',
            $request->clamped('count', 20, 8, 30),
        ));
    }

    public function familyFeud(PassAndPlayRequest $request): JsonResponse
    {
        return response()->json($this->party->feudBoards(
            $request->clamped('rounds', 3, 1, 5),
            $request->boolean('include_fast_money', true),
        ));
    }

    public function complete(CompletePartyRequest $request): JsonResponse
    {
        return response()->json($this->party->complete(
            $request->attributes->get('guest_uuid'),
            $request->validated(),
        ));
    }
}
