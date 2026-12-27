<?php

namespace App\Console\Commands;

use App\Events\Multiplayer\RoomUpdated;
use App\Models\GameRoom;
use App\Models\MatchmakingTicket;
use App\Services\MultiplayerRoomService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CleanupStaleMultiplayer extends Command
{
    private const ABANDONED_MINUTES = 30;

    protected $signature = 'multiplayer:cleanup-stale';

    protected $description = 'Expire stale matchmaking tickets and cancel idle waiting rooms and abandoned live matches';

    public function handle(MultiplayerRoomService $rooms): int
    {
        $now = Carbon::now();

        $tickets = MatchmakingTicket::where('status', 'searching')->where('expires_at', '<=', $now)
            ->update(['status' => 'expired']);

        $stale = GameRoom::where('status', 'waiting')->where('expires_at', '<=', $now)->get();
        $waiting = 0;
        foreach ($stale as $room) {
            // Conditional update: a host may have pressed start since the read above.
            if (GameRoom::whereKey($room->id)->where('status', 'waiting')->update(['status' => 'cancelled', 'ended_at' => $now])) {
                $waiting++;
                RoomUpdated::dispatch($room->code, $rooms->serializeRoom($room->refresh()));
            }
        }

        // Abandoned live matches: cancelled without touching Elo or match records.
        $abandoned = 0;
        $ids = GameRoom::whereIn('status', ['countdown', 'in_progress'])
            ->where('updated_at', '<', $now->copy()->subMinutes(self::ABANDONED_MINUTES))->pluck('id');
        foreach ($ids as $id) {
            $room = DB::transaction(function () use ($id, $now) {
                $locked = GameRoom::whereKey($id)->lockForUpdate()->first();
                if ($locked === null || ! in_array($locked->status, ['countdown', 'in_progress'], true)
                    || $locked->updated_at->gte($now->copy()->subMinutes(self::ABANDONED_MINUTES))) {
                    return null;
                }
                $locked->update(['status' => 'cancelled', 'ended_at' => $now]);

                return $locked;
            });
            if ($room !== null) {
                $abandoned++;
                RoomUpdated::dispatch($room->code, $rooms->serializeRoom($room));
            }
        }

        $this->info("Expired {$tickets} ticket(s), cancelled {$waiting} waiting and {$abandoned} abandoned room(s).");

        return self::SUCCESS;
    }
}
