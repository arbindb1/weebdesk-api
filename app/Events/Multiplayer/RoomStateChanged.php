<?php

namespace App\Events\Multiplayer;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class RoomStateChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly string $roomCode,
        public readonly string $status,
        public readonly ?int $countdownSeconds,
        public readonly ?string $startedAt,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("room.{$this->roomCode}");
    }

    public function broadcastAs(): string
    {
        return 'room.state_changed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'room_code' => $this->roomCode,
            'status' => $this->status,
            'countdown_seconds' => $this->countdownSeconds,
            'started_at' => $this->startedAt,
        ];
    }
}
