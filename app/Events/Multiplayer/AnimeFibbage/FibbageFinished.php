<?php

namespace App\Events\Multiplayer\AnimeFibbage;

class FibbageFinished extends FibbageMatchEvent
{
    public function broadcastAs(): string
    {
        return 'fibbage.finished';
    }
}
