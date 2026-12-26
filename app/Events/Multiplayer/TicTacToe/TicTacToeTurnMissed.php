<?php

namespace App\Events\Multiplayer\TicTacToe;

class TicTacToeTurnMissed extends TicTacToeMatchEvent
{
    public function broadcastAs(): string
    {
        return 'ttt.turn_missed';
    }
}
