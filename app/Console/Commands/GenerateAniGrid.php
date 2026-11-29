<?php

namespace App\Console\Commands;

use App\Services\AniGridConstraint;
use App\Services\AniGridService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Pre-builds an AniGrid from local data. Existing grids are never replaced. */
class GenerateAniGrid extends Command
{
    protected $signature = 'anigrid:generate {--date= : Y-m-d, defaults to today}';

    protected $description = 'Generate the daily AniGrid puzzle from the local anime table';

    public function handle(AniGridService $grid): int
    {
        $date = Carbon::parse($this->option('date') ?? 'today')->toDateString();

        try {
            $puzzle = $grid->puzzle($date);
        } catch (HttpException $e) {
            $this->error("No grid for {$date}: {$e->getMessage()}");

            return self::FAILURE;
        }

        $label = fn (array $c) => AniGridConstraint::fromArray($c)->label();
        $this->info("AniGrid for {$date}");
        $this->line('Rows: '.implode(' | ', array_map($label, $puzzle->rows)));
        $this->line('Cols: '.implode(' | ', array_map($label, $puzzle->cols)));

        return self::SUCCESS;
    }
}
