<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\AniGridGuessRequest;
use App\Http\Resources\AniGridGuessResource;
use App\Http\Resources\AniGridResource;
use App\Services\AniGridService;
use Illuminate\Http\Request;

class AniGridController extends Controller
{
    public function __construct(private AniGridService $grid) {}

    public function show(Request $request): AniGridResource
    {
        return new AniGridResource($this->grid->show($request->attributes->get('guest_uuid')));
    }

    public function guess(AniGridGuessRequest $request): AniGridGuessResource
    {
        return new AniGridGuessResource($this->grid->guess(
            $request->attributes->get('guest_uuid'),
            (int) $request->validated('row'),
            (int) $request->validated('col'),
            (int) $request->validated('anime_id'),
        ));
    }
}
