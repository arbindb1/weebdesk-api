<?php

use App\Models\PlayerProgression;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function player(): array
{
    return ['X-Guest-UUID' => (string) Str::uuid()];
}

function matchPayload(array $overrides = []): array
{
    return array_merge([
        'source' => 'poster_snipe',
        'won' => true,
        'score' => 2000,
        'rounds_played' => 10,
        'idempotency_key' => 'match-1',
    ], $overrides);
}

test('me auto-creates a default E-Rank progression', function () {
    $this->getJson('/api/v1/progression/me', player())
        ->assertOk()
        ->assertJsonPath('data.rank_tier', 'E-Rank')
        ->assertJsonPath('data.level', 1)
        ->assertJsonPath('data.xp', 0)
        ->assertJsonPath('data.recent_transactions', []);

    expect(PlayerProgression::count())->toBe(1);
});

test('record-match awards xp and coins, levels up, and updates stats', function () {
    $headers = player();

    $this->postJson('/api/v1/progression/record-match', matchPayload(), $headers)
        ->assertOk()
        ->assertJsonPath('data.duplicate', false)
        ->assertJsonPath('data.awarded.xp', 128)
        ->assertJsonPath('data.awarded.streak_bonus_xp', 25)
        ->assertJsonPath('data.awarded.coins', 26)
        ->assertJsonPath('data.awarded.leveled_up', true)
        ->assertJsonPath('data.awarded.new_level', 2)
        ->assertJsonPath('data.progression.current_level_xp', 28)
        ->assertJsonPath('data.progression.next_level_xp', 150)
        ->assertJsonPath('data.progression.current_streak', 1)
        ->assertJsonPath('data.progression.games_played', 1)
        ->assertJsonPath('data.progression.games_won', 1);

    // Second match same day: no streak bonus, a loss doesn't add a win.
    $this->postJson('/api/v1/progression/record-match', matchPayload(['idempotency_key' => 'match-2', 'won' => false]), $headers)
        ->assertOk()
        ->assertJsonPath('data.awarded.streak_bonus_xp', 0)
        ->assertJsonPath('data.progression.current_streak', 1)
        ->assertJsonPath('data.progression.games_played', 2)
        ->assertJsonPath('data.progression.games_won', 1);
});

test('a consecutive-day match grows the streak', function () {
    $headers = player();
    $this->postJson('/api/v1/progression/record-match', matchPayload(), $headers)->assertOk();
    PlayerProgression::query()->update(['last_played_date' => now('UTC')->subDay()->toDateString()]);

    $this->postJson('/api/v1/progression/record-match', matchPayload(['idempotency_key' => 'match-2']), $headers)
        ->assertOk()
        ->assertJsonPath('data.awarded.streak_bonus_xp', 35)
        ->assertJsonPath('data.progression.current_streak', 2)
        ->assertJsonPath('data.progression.longest_streak', 2);
});

test('replaying an idempotency key awards nothing', function () {
    $headers = player();
    $first = $this->postJson('/api/v1/progression/record-match', matchPayload(), $headers)->json('data.progression');

    $this->postJson('/api/v1/progression/record-match', matchPayload(), $headers)
        ->assertOk()
        ->assertJsonPath('data.duplicate', true)
        ->assertJsonPath('data.awarded', null)
        ->assertJsonPath('data.progression.xp', $first['xp'])
        ->assertJsonPath('data.progression.coins', $first['coins'])
        ->assertJsonPath('data.progression.games_played', 1);
});

test('invalid input is rejected', function () {
    $headers = player();

    $this->postJson('/api/v1/progression/record-match', matchPayload(['source' => 'nope']), $headers)->assertStatus(422);
    $this->postJson('/api/v1/progression/record-match', matchPayload(['score' => -5]), $headers)->assertStatus(422);
});
