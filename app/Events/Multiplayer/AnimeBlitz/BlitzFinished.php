<?php

namespace App\Events\Multiplayer\AnimeBlitz;

class BlitzFinished extends BlitzMatchEvent
{
    public function broadcastAs(): string
    {
        return 'blitz.finished';
    }
}
