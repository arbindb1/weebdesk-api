<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\CreateGuessWhoRoomRequest;
use App\Http\Requests\Arcade\GuessWhoAskRequest;
use App\Http\Requests\Arcade\GuessWhoCharacterRequest;
use App\Http\Requests\Arcade\JoinGuessWhoRoomRequest;
use App\Http\Resources\GuessWhoMatchResource;
use App\Services\GuessWhoMatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GuessWhoController extends Controller
{
    public function __construct(private readonly GuessWhoMatchService $matches) {}

    public function store(CreateGuessWhoRoomRequest $request): JsonResponse
    {
        $uuid = $this->guest($request);
        $match = $this->matches->create(
            $uuid,
            $request->string('player_name')->trim()->value(),
            $request->boolean('vs_bot'),
        );

        return (new GuessWhoMatchResource($match, $uuid))->response()->setStatusCode(201);
    }

    public function join(JoinGuessWhoRoomRequest $request, string $code): GuessWhoMatchResource
    {
        $uuid = $this->guest($request);
        $match = $this->matches->join($code, $uuid, $request->string('player_name')->trim()->value());

        return new GuessWhoMatchResource($match, $uuid);
    }

    public function show(Request $request, string $code): GuessWhoMatchResource
    {
        return new GuessWhoMatchResource($this->matches->refresh($code), $this->guest($request));
    }

    public function pick(GuessWhoCharacterRequest $request, string $code): GuessWhoMatchResource
    {
        $uuid = $this->guest($request);

        return new GuessWhoMatchResource($this->matches->pick($code, $uuid, $request->integer('character_id')), $uuid);
    }

    public function ask(GuessWhoAskRequest $request, string $code): GuessWhoMatchResource
    {
        $uuid = $this->guest($request);

        return new GuessWhoMatchResource($this->matches->ask($code, $uuid, $request->string('trait_key')->value()), $uuid);
    }

    public function guess(GuessWhoCharacterRequest $request, string $code): GuessWhoMatchResource
    {
        $uuid = $this->guest($request);

        return new GuessWhoMatchResource($this->matches->guess($code, $uuid, $request->integer('character_id')), $uuid);
    }

    private function guest(Request $request): string
    {
        $uuid = $request->attributes->get('guest_uuid');

        return is_string($uuid) ? $uuid : '';
    }
}
