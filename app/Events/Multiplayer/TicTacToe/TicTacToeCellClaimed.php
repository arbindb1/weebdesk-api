<?php

namespace App\Events\Multiplayer\TicTacToe;

class TicTacToeCellClaimed extends TicTacToeMatchEvent
{
    public function broadcastAs(): string
    {
        return 'ttt.cell_claimed';
    }
}
