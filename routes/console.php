<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Hourly and idempotent: a missed Monday tick is picked up by the next one.
Schedule::command('leagues:settle-week')->hourly();

// The overlap lock expires after 10 minutes, so a killed run cannot block cleanup for a day.
Schedule::command('multiplayer:cleanup-stale')->everyFiveMinutes()->withoutOverlapping(10);
