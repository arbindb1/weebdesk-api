<?php

namespace App\Events\Multiplayer\AnimeChain;

class ChainLinkAccepted extends ChainMatchEvent
{
    public function broadcastAs(): string
    {
        return 'chain.link_accepted';
    }
}
