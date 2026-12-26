<?php

namespace App\Events\Multiplayer;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class RoomPlayerKicked implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly string $roomCode,
        public readonly int $kickedProgressionId,
        public readonly string $serverNow,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("room.{$this->roomCode}");
    }

    public function broadcastAs(): string
    {
        return 'room.player_kicked';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'room_code' => $this->roomCode,
            'kicked_progression_id' => $this->kickedProgressionId,
            'server_now' => $this->serverNow,
        ];
    }
}
