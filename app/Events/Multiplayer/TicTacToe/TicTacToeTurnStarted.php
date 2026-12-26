<?php

namespace App\Events\Multiplayer\TicTacToe;

class TicTacToeTurnStarted extends TicTacToeMatchEvent
{
    public function broadcastAs(): string
    {
        return 'ttt.turn_started';
    }
}
