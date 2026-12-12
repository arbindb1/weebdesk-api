<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\BlindRankRequest;
use App\Http\Resources\AnimeSummaryResource;
use App\Http\Resources\BlindRankCharacterResource;
use App\Services\ArcadeDeckService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BlindRankController extends Controller
{
    public function __construct(private ArcadeDeckService $decks) {}

    public function index(BlindRankRequest $request): AnonymousResourceCollection
    {
        return $request->validated('type') === 'characters'
            ? BlindRankCharacterResource::collection($this->decks->blindRankCharacters($request->excludeIds()))
            : AnimeSummaryResource::collection($this->decks->blindRankAnime($request->excludeIds()));
    }
}
