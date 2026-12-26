<?php

namespace App\Events\Multiplayer\PosterSnipe;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Base for Poster Snipe 1v1 events; payloads are pre-sanitized by PosterSnipeMatchService. */
abstract class PosterSnipeMatchEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /** @param  array<string, mixed>  $payload */
    public function __construct(
        public readonly string $roomCode,
        public readonly array $payload,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("room.{$this->roomCode}");
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['room_code' => $this->roomCode] + $this->payload;
    }
}
