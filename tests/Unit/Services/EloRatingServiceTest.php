<?php

use App\Services\EloRatingService;

function elo(): EloRatingService
{
    return app(EloRatingService::class);
}

test('equal rating win at provisional K=40 gives +20 / -20', function () {
    $r = elo()->calculateHeadToHead(1000, 1000, 1.0, 0, 0);

    expect($r)->toMatchArray(['delta_a' => 20, 'delta_b' => -20, 'rating_a_after' => 1020, 'rating_b_after' => 980]);
});

test('an upset win gains more than a favourite win', function () {
    $upset = elo()->calculateHeadToHead(1000, 1400, 1.0, 20, 20)['delta_a'];
    $favourite = elo()->calculateHeadToHead(1400, 1000, 1.0, 20, 20)['delta_a'];

    expect($upset)->toBeGreaterThan($favourite);
});

test('a draw shifts rating toward the lower-rated player', function () {
    $r = elo()->calculateHeadToHead(1200, 1000, 0.5, 20, 20);

    expect($r['delta_a'])->toBeLessThan(0)->and($r['delta_b'])->toBeGreaterThan(0);
});

test('K-factor transitions 40 -> 24 -> 16', function () {
    expect(EloRatingService::kFactor(1000, 0))->toBe(40)
        ->and(EloRatingService::kFactor(1000, 14))->toBe(40)
        ->and(EloRatingService::kFactor(1000, 15))->toBe(24)
        ->and(EloRatingService::kFactor(1999, 50))->toBe(24)
        ->and(EloRatingService::kFactor(2000, 50))->toBe(16);
});

test('rating never drops below the floor of 100', function () {
    $r = elo()->calculateHeadToHead(110, 100, 0.0, 0, 0);

    expect($r['rating_a_after'])->toBe(100)->and($r['delta_a'])->toBe(-10);
});

test('brackets map elo ranges', function () {
    expect(elo()->bracketForElo(1049))->toMatchArray(['key' => 'novice', 'next_elo' => 1050])
        ->and(elo()->bracketForElo(1200)['key'])->toBe('captain')
        ->and(elo()->bracketForElo(1800))->toMatchArray(['key' => 'sovereign', 'next_elo' => null]);
});
