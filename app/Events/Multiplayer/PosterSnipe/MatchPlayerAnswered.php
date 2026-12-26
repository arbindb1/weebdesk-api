<?php

namespace App\Events\Multiplayer\PosterSnipe;

class MatchPlayerAnswered extends PosterSnipeMatchEvent
{
    public function broadcastAs(): string
    {
        return 'match.player_answered';
    }
}
