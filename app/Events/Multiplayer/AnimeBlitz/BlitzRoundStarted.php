<?php

namespace App\Events\Multiplayer\AnimeBlitz;

class BlitzRoundStarted extends BlitzMatchEvent
{
    public function broadcastAs(): string
    {
        return 'blitz.round_started';
    }
}
