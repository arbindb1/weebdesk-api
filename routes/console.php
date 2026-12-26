<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Hourly and idempotent: a missed Monday tick is picked up by the next one.
Schedule::command('leagues:settle-week')->hourly();

Schedule::command('multiplayer:cleanup-stale')->everyFiveMinutes();
