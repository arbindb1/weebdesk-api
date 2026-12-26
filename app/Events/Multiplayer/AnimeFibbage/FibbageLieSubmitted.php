<?php

namespace App\Events\Multiplayer\AnimeFibbage;

class FibbageLieSubmitted extends FibbageMatchEvent
{
    public function broadcastAs(): string
    {
        return 'fibbage.lie_submitted';
    }
}
