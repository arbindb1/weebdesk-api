<?php

namespace App\Console\Commands;

use App\Services\LeagueService;
use Illuminate\Console\Command;

class SettleWeeklyLeaguesCommand extends Command
{
    protected $signature = 'leagues:settle-week';

    protected $description = 'Settle finished weekly leagues: ranks, promotions, demotions and rewards';

    public function handle(LeagueService $leagues): int
    {
        $counts = $leagues->settleExpiredSeasons();

        $this->info("Settled {$counts['seasons']} season(s), {$counts['groups']} group(s).");

        return self::SUCCESS;
    }
}
