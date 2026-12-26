<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\FloorGuessRequest;
use App\Http\Requests\FloorSuggestRequest;
use App\Models\GameRoom;
use App\Models\PlayerProgression;
use App\Services\MultiplayerRoomService;
use App\Services\ProgressionService;
use App\Services\TheFloorMatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TheFloorPvpController extends Controller
{
    public function __construct(
        private readonly TheFloorMatchService $match,
        private readonly MultiplayerRoomService $rooms,
        private readonly ProgressionService $progression,
    ) {}

    public function state(Request $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);

        return response()->json(['data' => $this->match->getSanitizedState($room, $player)]);
    }

    public function suggest(FloorSuggestRequest $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);

        return response()->json(['data' => $this->match->suggestTitles($room, $player, (string) $request->validated('q', ''))]);
    }

    public function guess(FloorGuessRequest $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);
        $animeId = $request->validated('anime_id');

        return response()->json(['data' => $this->match->submitGuess(
            $room, $player, $animeId !== null ? (int) $animeId : null, $request->validated('title'),
        )]);
    }

    public function pass(Request $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);

        return response()->json(['data' => $this->match->passCard($room, $player)]);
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
        if ($room->game_type !== TheFloorMatchService::GAME_TYPE) {
            abort(404, 'This room is not a The Floor match.');
        }
        if ($this->rooms->activeParticipant($player, $code) === null) {
            abort(403, 'You are not in this room.');
        }

        return [$room, $player];
    }
}
