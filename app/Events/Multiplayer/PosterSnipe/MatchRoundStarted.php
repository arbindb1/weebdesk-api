<?php

namespace App\Events\Multiplayer\PosterSnipe;

class MatchRoundStarted extends PosterSnipeMatchEvent
{
    public function broadcastAs(): string
    {
        return 'match.round_started';
    }
}
