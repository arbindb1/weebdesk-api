<?php

namespace App\Console\Commands;

use App\Events\Multiplayer\RoomUpdated;
use App\Models\GameRoom;
use App\Models\MatchmakingTicket;
use App\Services\MultiplayerRoomService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class CleanupStaleMultiplayer extends Command
{
    protected $signature = 'multiplayer:cleanup-stale';

    protected $description = 'Expire stale matchmaking tickets and cancel idle waiting rooms';

    public function handle(MultiplayerRoomService $rooms): int
    {
        $now = Carbon::now();

        $tickets = MatchmakingTicket::where('status', 'searching')->where('expires_at', '<=', $now)
            ->update(['status' => 'expired']);

        $stale = GameRoom::where('status', 'waiting')->where('expires_at', '<=', $now)->get();
        foreach ($stale as $room) {
            $room->update(['status' => 'cancelled', 'ended_at' => $now]);
            RoomUpdated::dispatch($room->code, $rooms->serializeRoom($room));
        }

        $this->info("Expired {$tickets} ticket(s), cancelled {$stale->count()} room(s).");

        return self::SUCCESS;
    }
}
