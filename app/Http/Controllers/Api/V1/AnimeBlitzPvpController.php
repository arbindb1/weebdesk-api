<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PosterSnipeAnswerRequest;
use App\Models\GameRoom;
use App\Models\PlayerProgression;
use App\Services\AnimeBlitzMatchService;
use App\Services\MultiplayerRoomService;
use App\Services\ProgressionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnimeBlitzPvpController extends Controller
{
    public function __construct(
        private readonly AnimeBlitzMatchService $match,
        private readonly MultiplayerRoomService $rooms,
        private readonly ProgressionService $progression,
    ) {}

    public function state(Request $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);

        return response()->json(['data' => $this->match->getSanitizedState($room, $player)]);
    }

    public function answer(PosterSnipeAnswerRequest $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);

        return response()->json(['data' => $this->match->submitAnswer(
            $room, $player, (int) $request->validated('round_index'), $request->validated('option_id'),
        )]);
    }

    public function tick(Request $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);

        return response()->json(['data' => $this->match->tick($room, $player)]);
    }

    public function forfeit(Request $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);

        return response()->json(['data' => $this->match->forfeit($room, $player)]);
    }

    /** @return array{GameRoom, PlayerProgression} */
    private function context(Request $request, string $code): array
    {
        $player = $this->progression->forGuest($request->attributes->get('guest_uuid'));
        $room = $this->rooms->findRoom($code);
        if ($room->game_type !== AnimeBlitzMatchService::GAME_TYPE) {
            abort(404, 'This room is not a Anime Blitz Duel match.');
        }
        if ($this->rooms->activeParticipant($player, $code) === null) {
            abort(403, 'You are not in this room.');
        }

        return [$room, $player];
    }
}
