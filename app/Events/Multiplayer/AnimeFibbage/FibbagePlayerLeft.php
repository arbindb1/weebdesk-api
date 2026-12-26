<?php

namespace App\Events\Multiplayer\AnimeFibbage;

class FibbagePlayerLeft extends FibbageMatchEvent
{
    public function broadcastAs(): string
    {
        return 'fibbage.player_left';
    }
}
