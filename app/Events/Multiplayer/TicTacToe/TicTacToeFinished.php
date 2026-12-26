<?php

namespace App\Events\Multiplayer\TicTacToe;

class TicTacToeFinished extends TicTacToeMatchEvent
{
    public function broadcastAs(): string
    {
        return 'ttt.finished';
    }
}
