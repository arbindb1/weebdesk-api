<?php

namespace App\Events\Multiplayer\AnimeChain;

class ChainTurnTimedOut extends ChainMatchEvent
{
    public function broadcastAs(): string
    {
        return 'chain.turn_timed_out';
    }
}
