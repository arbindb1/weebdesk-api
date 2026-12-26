<?php

namespace App\Events\Multiplayer\TheFloor;

class FloorCardSolved extends FloorMatchEvent
{
    public function broadcastAs(): string
    {
        return 'floor.card_solved';
    }
}
