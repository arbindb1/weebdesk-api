<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\CreateImposterRoomRequest;
use App\Http\Requests\Arcade\ImposterClueRequest;
use App\Http\Requests\Arcade\ImposterVoteRequest;
use App\Http\Requests\Arcade\JoinImposterRoomRequest;
use App\Http\Resources\ImposterRoomResource;
use App\Models\ImposterRoom;
use App\Services\ImposterMatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ImposterController extends Controller
{
    public function __construct(private readonly ImposterMatchService $imposter) {}

    public function store(CreateImposterRoomRequest $request): JsonResponse
    {
        $uuid = $this->guest($request);
        $room = $this->imposter->create(
            $uuid,
            $request->string('player_name')->trim()->value(),
            $request->integer('clue_cycles', 2),
            $request->boolean('imposter_hint_enabled'),
        );

        return $this->respond($room, $uuid)->response()->setStatusCode(201);
    }

    public function join(JoinImposterRoomRequest $request, string $code): ImposterRoomResource
    {
        $uuid = $this->guest($request);

        return $this->respond($this->imposter->join($code, $uuid, $request->string('player_name')->trim()->value()), $uuid);
    }

    public function start(Request $request, string $code): ImposterRoomResource
    {
        $uuid = $this->guest($request);

        return $this->respond($this->imposter->start($code, $uuid), $uuid);
    }

    public function show(Request $request, string $code): ImposterRoomResource
    {
        $uuid = $this->guest($request);
        $room = $this->imposter->refresh($code);
        abort_if(! $room->hasPlayer($uuid), 403, 'You are not a player in this room.');

        return $this->respond($room, $uuid);
    }

    public function clue(ImposterClueRequest $request, string $code): ImposterRoomResource
    {
        $uuid = $this->guest($request);

        return $this->respond($this->imposter->submitClue($code, $uuid, $request->string('word')->value()), $uuid);
    }

    public function vote(ImposterVoteRequest $request, string $code): ImposterRoomResource
    {
        $uuid = $this->guest($request);

        return $this->respond($this->imposter->vote($code, $uuid, $request->integer('target_id')), $uuid);
    }

    public function nextRound(Request $request, string $code): ImposterRoomResource
    {
        $uuid = $this->guest($request);

        return $this->respond($this->imposter->nextRound($code, $uuid), $uuid);
    }

    /** Best effort for the caller: leaving a room twice is fine. */
    public function leave(Request $request, string $code): Response
    {
        $this->imposter->leave($code, $this->guest($request));

        return response()->noContent();
    }

    /** One secret character for the offline Pass the Phone mode. */
    public function randomCharacter(): JsonResponse
    {
        $character = $this->imposter->randomCharacter();

        return response()->json(['data' => [
            'name' => $character->name,
            'series' => $character->anime_title,
            'image_url' => $character->image_url,
        ]]);
    }

    private function respond(ImposterRoom $room, string $uuid): ImposterRoomResource
    {
        return new ImposterRoomResource($room, $uuid);
    }

    private function guest(Request $request): string
    {
        $uuid = $request->attributes->get('guest_uuid');

        return is_string($uuid) ? $uuid : '';
    }
}
