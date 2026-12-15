<?php

namespace Database\Seeders;

use App\Services\WyrArtService;
use Illuminate\Database\Seeder;

/** Fills empty Would You Rather images from synced anime and characters. Safe to run again. */
class WyrArtSeeder extends Seeder
{
    public function run(WyrArtService $art): void
    {
        $this->command?->info("Would You Rather: filled {$art->fill()} images.");
    }
}
