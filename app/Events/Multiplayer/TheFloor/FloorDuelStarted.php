<?php

namespace App\Events\Multiplayer\TheFloor;

class FloorDuelStarted extends FloorMatchEvent
{
    public function broadcastAs(): string
    {
        return 'floor.duel_started';
    }
}
