<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\TicTacToeMoveRequest;
use App\Http\Requests\TicTacToeSuggestRequest;
use App\Models\GameRoom;
use App\Models\PlayerProgression;
use App\Services\AnimeTicTacToeMatchService;
use App\Services\MultiplayerRoomService;
use App\Services\ProgressionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnimeTicTacToePvpController extends Controller
{
    public function __construct(
        private readonly AnimeTicTacToeMatchService $match,
        private readonly MultiplayerRoomService $rooms,
        private readonly ProgressionService $progression,
    ) {}

    public function state(Request $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);

        return response()->json(['data' => $this->match->getSanitizedState($room, $player)]);
    }

    public function suggest(TicTacToeSuggestRequest $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);

        return response()->json(['data' => $this->match->suggestTitles($room, $player, (string) $request->validated('q', ''))]);
    }

    public function move(TicTacToeMoveRequest $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);
        $animeId = $request->validated('anime_id');

        return response()->json(['data' => $this->match->submitMove(
            $room, $player, (int) $request->validated('cell_index'), $animeId !== null ? (int) $animeId : null, $request->validated('title'),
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
        if ($room->game_type !== AnimeTicTacToeMatchService::GAME_TYPE) {
            abort(404, 'This room is not a Tic-Tac-Toe match.');
        }
        if ($this->rooms->activeParticipant($player, $code) === null) {
            abort(403, 'You are not in this room.');
        }

        return [$room, $player];
    }
}
