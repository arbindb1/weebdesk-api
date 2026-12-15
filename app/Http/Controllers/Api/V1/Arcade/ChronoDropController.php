<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\ChronoDropRequest;
use App\Http\Resources\ChronoDropResource;
use App\Services\ArcadeDeckService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ChronoDropController extends Controller
{
    public function __construct(private ArcadeDeckService $decks) {}

    public function index(ChronoDropRequest $request): AnonymousResourceCollection
    {
        return ChronoDropResource::collection($this->decks->chronoDrop($request->excludeIds()));
    }
}
