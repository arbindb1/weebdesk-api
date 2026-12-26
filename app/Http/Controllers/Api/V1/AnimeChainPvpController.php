<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnimeChainSubmitRequest;
use App\Http\Requests\AnimeChainSuggestRequest;
use App\Models\GameRoom;
use App\Models\PlayerProgression;
use App\Services\AnimeChainMatchService;
use App\Services\MultiplayerRoomService;
use App\Services\ProgressionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnimeChainPvpController extends Controller
{
    public function __construct(
        private readonly AnimeChainMatchService $match,
        private readonly MultiplayerRoomService $rooms,
        private readonly ProgressionService $progression,
    ) {}

    public function state(Request $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);

        return response()->json(['data' => $this->match->getSanitizedState($room, $player)]);
    }

    public function suggest(AnimeChainSuggestRequest $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);

        return response()->json(['data' => $this->match->suggestTitles($room, $player, (string) $request->validated('q', ''))]);
    }

    public function submit(AnimeChainSubmitRequest $request, string $code): JsonResponse
    {
        [$room, $player] = $this->context($request, $code);
        $animeId = $request->validated('anime_id');

        return response()->json(['data' => $this->match->submitLink(
            $room, $player, $animeId !== null ? (int) $animeId : null, $request->validated('title'),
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
        if ($room->game_type !== AnimeChainMatchService::GAME_TYPE) {
            abort(404, 'This room is not an Anime Chain match.');
        }
        if ($this->rooms->activeParticipant($player, $code) === null) {
            abort(403, 'You are not in this room.');
        }

        return [$room, $player];
    }
}
