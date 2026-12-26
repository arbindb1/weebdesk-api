<?php

namespace App\Events\Multiplayer;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class RoomUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /** @param array<string, mixed> $room viewer-neutral snapshot */
    public function __construct(public readonly string $roomCode, public readonly array $room) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("room.{$this->roomCode}");
    }

    public function broadcastAs(): string
    {
        return 'room.updated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['room' => $this->room];
    }
}
