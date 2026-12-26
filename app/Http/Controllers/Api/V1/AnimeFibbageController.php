<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\FibbageLieRequest;
use App\Http\Requests\FibbageVoteRequest;
use App\Models\GameRoom;
use App\Models\PlayerProgression;
use App\Services\AnimeFibbageMatchService;
use App\Services\MultiplayerRoomService;
use App\Services\ProgressionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnimeFibbageController extends Controller
{
    public function __construct(
        private readonly AnimeFibbageMatchService $match,
        private readonly MultiplayerRoomService $rooms,
        private readonly ProgressionService $progression,
    ) {}

    public function state(Request $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);

        return response()->json(['data' => $this->match->getSanitizedState($room, $player)]);
    }

    public function lie(FibbageLieRequest $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);

        return response()->json(['data' => $this->match->submitLie(
            $room, $player, (int) $request->validated('round_index'), (string) $request->validated('lie_text'),
        )]);
    }

    public function vote(FibbageVoteRequest $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);

        return response()->json(['data' => $this->match->submitVote(
            $room, $player, (int) $request->validated('round_index'), (string) $request->validated('choice_id'),
        )]);
    }

    public function tick(Request $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);

        return response()->json(['data' => $this->match->tick($room, $player)]);
    }

    public function leave(Request $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);

        return response()->json(['data' => $this->match->leaveMatch($room, $player)]);
    }

    /** @return array{GameRoom, PlayerProgression} */
    private function context(Request $request, string $code): array
    {
        $player = $this->progression->forGuest($request->attributes->get('guest_uuid'));
        $room = $this->rooms->findRoom($code);
        if ($room->game_type !== AnimeFibbageMatchService::GAME_TYPE) {
            abort(404, 'This room is not an Anime Fibbage match.');
        }
        if ($this->rooms->activeParticipant($player, $code) === null) {
            abort(403, 'You are not in this room.');
        }

        return [$room, $player];
    }
}
