<?php

namespace App\Http\Controllers\Api\V1\Multiplayer;

use App\Http\Controllers\Controller;
use App\Models\PlayerProgression;
use App\Services\MatchmakingService;
use App\Services\MultiplayerRoomService;
use App\Services\ProgressionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MultiplayerController extends Controller
{
    public function __construct(
        private readonly ProgressionService $progression,
        private readonly MultiplayerRoomService $rooms,
        private readonly MatchmakingService $matchmaking,
    ) {}

    public function broadcastAuth(Request $request): JsonResponse
    {
        $data = $request->validate([
            'socket_id' => ['required', 'string', 'max:100'],
            'channel_name' => ['required', 'string', 'max:100'],
        ]);
        $player = $this->player($request);
        $channel = $data['channel_name'];

        $allowed = match (true) {
            (bool) preg_match('/^private-player\.(\d+)$/', $channel, $m) => (int) $m[1] === $player->id,
            (bool) preg_match('/^private-room\.([A-Za-z0-9]{1,8})$/', $channel, $m) => $this->canListenToRoom($player, $m[1]),
            default => false,
        };
        if (! $allowed) {
            return response()->json(['message' => 'Forbidden channel.'], 403);
        }

        $app = config('reverb.apps.apps.0');
        $signature = hash_hmac('sha256', "{$data['socket_id']}:{$channel}", (string) $app['secret']);

        return response()->json(['auth' => "{$app['key']}:{$signature}"]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'game_type' => ['required', Rule::in(MultiplayerRoomService::GAME_TYPES)],
            'mode' => ['required', Rule::in(MultiplayerRoomService::MODES)],
            'is_ranked' => ['nullable', 'boolean'],
            'settings' => ['nullable', 'array'],
        ]);
        $player = $this->player($request);
        $room = $this->rooms->createRoom(
            $player, $data['game_type'], $data['mode'],
            $request->boolean('is_ranked') && $data['mode'] === 'pvp_1v1',
            $data['settings'] ?? [],
        );

        return $this->room($room, $player, 201);
    }

    public function show(Request $request, string $code): JsonResponse
    {
        $player = $this->player($request);
        $room = $this->rooms->findRoom($code);
        if ($this->rooms->activeParticipant($player, $code) === null) {
            abort(403, 'You are not in this room.');
        }

        return $this->room($room, $player);
    }

    public function join(Request $request, string $code): JsonResponse
    {
        $player = $this->player($request);

        return $this->room($this->rooms->joinRoom($player, $code), $player);
    }

    public function ready(Request $request, string $code): JsonResponse
    {
        $data = $request->validate(['is_ready' => ['required', 'boolean']]);
        $player = $this->player($request);

        return $this->room($this->rooms->setReady($player, $code, (bool) $data['is_ready']), $player);
    }

    public function leave(Request $request, string $code): JsonResponse
    {
        $player = $this->player($request);

        return $this->room($this->rooms->leaveRoom($player, $code), $player);
    }

    public function start(Request $request, string $code): JsonResponse
    {
        $player = $this->player($request);

        return $this->room($this->rooms->startRoom($player, $code), $player);
    }

    public function activeRoom(Request $request): JsonResponse
    {
        $player = $this->player($request);
        $room = $this->rooms->activeRoom($player);

        return response()->json(['data' => ['active_room' => $room ? $this->rooms->serializeRoom($room, $player) : null]]);
    }

    public function preview(Request $request, string $code): JsonResponse
    {
        $room = $this->rooms->findRoom($code);

        return response()->json(['data' => $this->rooms->previewRoom($room, $this->player($request))]);
    }

    public function rematch(Request $request, string $code): JsonResponse
    {
        $player = $this->player($request);
        [$room, $created] = $this->rooms->rematch($player, $code);

        return response()->json(['data' => [
            'rematch_room' => $this->rooms->serializeRoom($room, $player),
            'created' => $created,
        ]]);
    }

    public function kick(Request $request, string $code): JsonResponse
    {
        $data = $request->validate(['progression_id' => ['required', 'integer']]);
        $player = $this->player($request);

        return $this->room($this->rooms->kickPlayer($player, $code, (int) $data['progression_id']), $player);
    }

    public function joinQueue(Request $request): JsonResponse
    {
        $data = $request->validate([
            'game_type' => ['required', Rule::in(array_diff(MultiplayerRoomService::GAME_TYPES, ['fibbage']))],
        ]);

        return response()->json(['data' => $this->matchmaking->joinQueue($this->player($request), $data['game_type'])]);
    }

    public function leaveQueue(Request $request): JsonResponse
    {
        $this->matchmaking->leaveQueue($this->player($request));

        return response()->json(['data' => ['status' => 'cancelled']]);
    }

    public function queueStatus(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->matchmaking->status($this->player($request))]);
    }

    /** Kicked and departed players lose their seat row; a mid-match Fibbage leaver keeps it, so check that list too. */
    private function canListenToRoom(PlayerProgression $player, string $code): bool
    {
        $seat = $this->rooms->activeParticipant($player, $code);

        return $seat !== null && ! in_array($player->id, $seat->room->state['left_progression_ids'] ?? [], true);
    }

    private function room($room, PlayerProgression $player, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->rooms->serializeRoom($room, $player)], $status);
    }

    private function player(Request $request): PlayerProgression
    {
        return $this->progression->forGuest($request->attributes->get('guest_uuid'));
    }
}
