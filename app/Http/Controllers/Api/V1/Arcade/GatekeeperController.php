<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\GatekeeperDeckRequest;
use App\Http\Resources\GatekeeperIdResource;
use App\Services\ArcadePoolService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GatekeeperController extends Controller
{
    public function deck(GatekeeperDeckRequest $request, ArcadePoolService $pools): AnonymousResourceCollection
    {
        $limit = (int) ($request->validated('limit') ?? ArcadePoolService::DEFAULT_DECK);

        return GatekeeperIdResource::collection($pools->gatekeeperDeck($limit, $request->excludeIds()));
    }
}
