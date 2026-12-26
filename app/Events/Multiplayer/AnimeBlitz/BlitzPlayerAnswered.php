<?php

namespace App\Events\Multiplayer\AnimeBlitz;

class BlitzPlayerAnswered extends BlitzMatchEvent
{
    public function broadcastAs(): string
    {
        return 'blitz.player_answered';
    }
}
