<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\PosterSnipeGuessRequest;
use App\Http\Resources\PosterSnipeResource;
use App\Services\PosterSnipeService;
use Illuminate\Http\Request;

class PosterSnipeController extends Controller
{
    public function __construct(private PosterSnipeService $snipe) {}

    public function show(Request $request): PosterSnipeResource
    {
        return new PosterSnipeResource($this->snipe->show($request->attributes->get('guest_uuid')));
    }

    public function guess(PosterSnipeGuessRequest $request): PosterSnipeResource
    {
        return new PosterSnipeResource($this->snipe->guess(
            $request->attributes->get('guest_uuid'),
            $request->validated('guess'),
        ));
    }
}
