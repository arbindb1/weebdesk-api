<?php

namespace App\Events\Multiplayer\AnimeChain;

class ChainFinished extends ChainMatchEvent
{
    public function broadcastAs(): string
    {
        return 'chain.finished';
    }
}
