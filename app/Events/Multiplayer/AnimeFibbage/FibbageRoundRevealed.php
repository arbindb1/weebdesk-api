<?php

namespace App\Events\Multiplayer\AnimeFibbage;

class FibbageRoundRevealed extends FibbageMatchEvent
{
    public function broadcastAs(): string
    {
        return 'fibbage.round_revealed';
    }
}
