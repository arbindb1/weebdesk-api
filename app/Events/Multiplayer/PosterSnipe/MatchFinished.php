<?php

namespace App\Events\Multiplayer\PosterSnipe;

class MatchFinished extends PosterSnipeMatchEvent
{
    public function broadcastAs(): string
    {
        return 'match.finished';
    }
}
