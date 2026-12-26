<?php

use App\Models\MatchRecord;
use App\Models\PlayerProgression;
use App\Services\EloRatingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function eloGuest(): array
{
    return ['X-Guest-UUID' => (string) Str::uuid()];
}

function eloProgression(array $headers): PlayerProgression
{
    return PlayerProgression::firstOrCreate(['guest_uuid' => $headers['X-Guest-UUID']]);
}

function eloRecord(array $headers, array $overrides = []): void
{
    test()->postJson('/api/v1/progression/record-match', array_merge([
        'source' => 'poster_snipe', 'won' => true, 'score' => 500, 'rounds_played' => 5,
        'idempotency_key' => (string) Str::uuid(),
    ], $overrides), $headers)->assertOk();
}

test('record-match logs a match once and history returns it', function () {
    $h = eloGuest();
    eloRecord($h, ['idempotency_key' => 'dup']);
    eloRecord($h, ['idempotency_key' => 'dup']);

    expect(MatchRecord::count())->toBe(1);

    $this->getJson('/api/v1/matches/history', $h)->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.game_type', 'poster_snipe')
        ->assertJsonPath('data.0.mode', 'solo')
        ->assertJsonPath('data.0.is_ranked', false)
        ->assertJsonPath('data.0.result', 'win')
        ->assertJsonPath('data.0.elo_delta', 0)
        ->assertJsonPath('data.0.opponent', null);

    $this->getJson('/api/v1/progression/me', $h)
        ->assertJsonPath('data.peak_elo', 1000)
        ->assertJsonPath('data.ranked_matches_played', 0)
        ->assertJsonPath('data.elo_bracket.key', 'novice');
});

test('settlePvpMatch updates both players, history, stats and leaderboard', function () {
    $ha = eloGuest();
    $hb = eloGuest();
    $a = eloProgression($ha);
    $b = eloProgression($hb);

    $result = app(EloRatingService::class)->settlePvpMatch($a, $b, $a->id, 'tic_tac_toe', 'room-1', 3, 1);
    expect($result['duplicate'])->toBeFalse();

    $dup = app(EloRatingService::class)->settlePvpMatch($a, $b, $a->id, 'tic_tac_toe', 'room-1', 3, 1);
    expect($dup['duplicate'])->toBeTrue()->and(MatchRecord::count())->toBe(1);

    $a->refresh();
    $b->refresh();
    expect($a->elo_rating)->toBe(1020)->and($a->peak_elo)->toBe(1020)
        ->and($a->ranked_wins)->toBe(1)->and($a->ranked_matches_played)->toBe(1)
        ->and($b->elo_rating)->toBe(980)->and($b->peak_elo)->toBe(1000)->and($b->ranked_wins)->toBe(0);

    $this->getJson('/api/v1/matches/history', $ha)
        ->assertJsonPath('data.0.mode', 'pvp_1v1')
        ->assertJsonPath('data.0.elo_delta', 20)
        ->assertJsonPath('data.0.opponent.elo_rating', 980)
        ->assertJsonStructure(['data' => [['opponent' => ['display_name', 'rank_tier', 'level', 'elo_rating', 'mascot_loadout']]]]);
    $this->getJson('/api/v1/matches/history', $hb)
        ->assertJsonPath('data.0.result', 'loss')
        ->assertJsonPath('data.0.elo_delta', -20);

    $this->getJson('/api/v1/matches/stats', $ha)
        ->assertJsonPath('data.summary.ranked_win_rate', 100)
        ->assertJsonPath('data.summary.total_matches', 1)
        ->assertJsonCount(1, 'data.elo_trend')
        ->assertJsonPath('data.elo_trend.0.elo_after', 1020)
        ->assertJsonPath('data.per_game.0.game_type', 'tic_tac_toe');

    $this->getJson('/api/v1/leaderboard/elo', $hb)
        ->assertJsonPath('data.leaderboard.0.elo_rating', 1020)
        ->assertJsonPath('data.leaderboard.1.elo_rating', 980)
        ->assertJsonPath('data.my_rank.rank', 2)
        ->assertJsonPath('data.my_rank.total_players', 2);
});

test('settlePvpMatch rejects self-play', function () {
    $a = eloProgression(eloGuest());

    app(EloRatingService::class)->settlePvpMatch($a, $a, $a->id, 'tic_tac_toe', 'self');
})->throws(InvalidArgumentException::class);

test('history filters by game_type, mode and ranked_only', function () {
    $h = eloGuest();
    $opp = eloProgression(eloGuest());
    eloRecord($h, ['source' => 'poster_snipe']);
    eloRecord($h, ['source' => 'weeb_feud']);
    app(EloRatingService::class)->settlePvpMatch(eloProgression($h), $opp, null, 'anime_chain', 'draw-1');

    $count = fn (string $qs) => count($this->getJson('/api/v1/matches/history?'.$qs, $h)->assertOk()->json('data'));

    expect($count(''))->toBe(3)
        ->and($count('game_type=weeb_feud'))->toBe(1)
        ->and($count('mode=party'))->toBe(1)
        ->and($count('mode=solo'))->toBe(1)
        ->and($count('ranked_only=1'))->toBe(1)
        ->and($count('mode=pvp_1v1&ranked_only=1'))->toBe(1);
});
