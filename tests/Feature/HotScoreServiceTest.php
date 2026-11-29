<?php

use App\Services\HotScoreService;
use Illuminate\Support\Carbon;

it('ranks a more recent post above an older one with the same net votes', function () {
    $service = new HotScoreService;

    $recent = $service->score(10, 0, now());
    $old = $service->score(10, 0, now()->subDays(30));

    expect($recent)->toBeGreaterThan($old);
});

it('ranks a higher net score above a lower one at the same instant', function () {
    $service = new HotScoreService;
    $now = Carbon::now();

    $strong = $service->score(50, 2, $now);
    $weak = $service->score(5, 2, $now);

    expect($strong)->toBeGreaterThan($weak);
});

it('treats a net-negative score as worse than a neutral one', function () {
    $service = new HotScoreService;
    $now = Carbon::now();

    expect($service->score(1, 10, $now))->toBeLessThan($service->score(1, 1, $now));
});
