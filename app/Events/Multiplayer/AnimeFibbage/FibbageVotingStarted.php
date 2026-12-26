<?php

namespace App\Events\Multiplayer\AnimeFibbage;

class FibbageVotingStarted extends FibbageMatchEvent
{
    public function broadcastAs(): string
    {
        return 'fibbage.voting_started';
    }
}
