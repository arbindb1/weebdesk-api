<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\CharacterWordleGuessRequest;
use App\Http\Resources\CharacterWordleResource;
use App\Services\CharacterWordleService;
use Illuminate\Http\Request;

class CharacterWordleController extends Controller
{
    public function __construct(private CharacterWordleService $wordle) {}

    public function show(Request $request): CharacterWordleResource
    {
        return new CharacterWordleResource($this->wordle->show($request->attributes->get('guest_uuid')));
    }

    public function guess(CharacterWordleGuessRequest $request): CharacterWordleResource
    {
        return new CharacterWordleResource($this->wordle->guess(
            $request->attributes->get('guest_uuid'),
            $request->integer('character_id'),
        ));
    }
}
