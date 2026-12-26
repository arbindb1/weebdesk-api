<?php

namespace App\Events\Multiplayer\TheFloor;

class FloorFinished extends FloorMatchEvent
{
    public function broadcastAs(): string
    {
        return 'floor.finished';
    }
}
