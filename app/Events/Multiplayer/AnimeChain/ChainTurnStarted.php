<?php

namespace App\Events\Multiplayer\AnimeChain;

class ChainTurnStarted extends ChainMatchEvent
{
    public function broadcastAs(): string
    {
        return 'chain.turn_started';
    }
}
