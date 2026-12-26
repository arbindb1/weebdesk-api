<?php

namespace App\Events\Multiplayer;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class MatchFound implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /** @param array<string, mixed> $room */
    public function __construct(
        public readonly int $progressionId,
        public readonly int $ticketId,
        public readonly array $room,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("player.{$this->progressionId}");
    }

    public function broadcastAs(): string
    {
        return 'match.found';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['ticket_id' => $this->ticketId, 'room' => $this->room];
    }
}
