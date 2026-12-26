<?php

namespace App\Events\Multiplayer\AnimeFibbage;

class FibbageVoteSubmitted extends FibbageMatchEvent
{
    public function broadcastAs(): string
    {
        return 'fibbage.vote_submitted';
    }
}
