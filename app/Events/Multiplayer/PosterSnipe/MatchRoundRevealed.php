<?php

namespace App\Events\Multiplayer\PosterSnipe;

class MatchRoundRevealed extends PosterSnipeMatchEvent
{
    public function broadcastAs(): string
    {
        return 'match.round_revealed';
    }
}
