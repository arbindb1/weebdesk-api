<?php

namespace App\Events\Multiplayer\TheFloor;

class FloorCardPassed extends FloorMatchEvent
{
    public function broadcastAs(): string
    {
        return 'floor.card_passed';
    }
}
