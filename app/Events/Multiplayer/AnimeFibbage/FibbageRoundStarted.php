<?php

namespace App\Events\Multiplayer\AnimeFibbage;

class FibbageRoundStarted extends FibbageMatchEvent
{
    public function broadcastAs(): string
    {
        return 'fibbage.round_started';
    }
}
