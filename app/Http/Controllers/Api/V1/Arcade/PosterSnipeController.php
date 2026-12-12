<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\PosterSnipeGuessRequest;
use App\Http\Requests\Arcade\PosterSnipeShowRequest;
use App\Http\Requests\Arcade\PosterSnipeSkipRequest;
use App\Http\Resources\PosterSnipeCatalogResource;
use App\Http\Resources\PosterSnipeResource;
use App\Services\PosterSnipeCatalogService;
use App\Services\PosterSnipeService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PosterSnipeController extends Controller
{
    public function __construct(private PosterSnipeService $snipe) {}

    public function catalog(PosterSnipeCatalogService $catalog): AnonymousResourceCollection
    {
        return PosterSnipeCatalogResource::collection($catalog->all());
    }

    public function skip(PosterSnipeSkipRequest $request): PosterSnipeResource
    {
        return new PosterSnipeResource($this->snipe->skip(
            $request->attributes->get('guest_uuid'),
            $this->round($request),
            $request->excludeIds(),
        ));
    }

    public function show(PosterSnipeShowRequest $request): PosterSnipeResource
    {
        return new PosterSnipeResource($this->snipe->show($request->attributes->get('guest_uuid'), $this->round($request), $request->excludeIds()));
    }

    public function guess(PosterSnipeGuessRequest $request): PosterSnipeResource
    {
        return new PosterSnipeResource($this->snipe->guess(
            $request->attributes->get('guest_uuid'),
            (string) $request->validated('guess'),
            $this->round($request),
            $request->excludeIds(),
        ));
    }

    /** 0 is the daily puzzle; higher numbers are practice rounds. */
    private function round(Request $request): int
    {
        return max(0, min(200, $request->integer('round')));
    }
}
