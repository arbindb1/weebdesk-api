<?php

namespace App\Events\Multiplayer\AnimeBlitz;

class BlitzRoundRevealed extends BlitzMatchEvent
{
    public function broadcastAs(): string
    {
        return 'blitz.round_revealed';
    }
}
