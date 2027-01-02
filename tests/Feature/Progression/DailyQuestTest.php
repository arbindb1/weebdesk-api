<?php

use App\Models\PlayerProgression;
use App\Services\DailyQuestService;
use App\Services\ProgressionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->travelTo(Carbon::parse('2027-01-04 12:00:00', 'UTC')));

function questRecord(array $headers, string $source, string $key, int $score = 1000, bool $won = true)
{
    return test()->postJson('/api/v1/progression/record-match', [
        'source' => $source, 'won' => $won, 'score' => $score, 'rounds_played' => 5, 'idempotency_key' => $key,
    ], $headers)->assertOk();
}

/** Plays enough of everything to finish any possible quest. */
function questGrind(array $headers): void
{
    foreach (['poster_snipe', 'guild_gatekeeper', 'blind_rank', 'anime_blitz', 'seal_clash'] as $source) {
        questRecord($headers, $source, "{$source}-1");
        questRecord($headers, $source, "{$source}-2");
    }
}

test('everyone gets the same three unfinished quests, and they change with the day', function () {
    $today = $this->getJson('/api/v1/progression/me', guest())->assertOk()
        ->assertJsonCount(3, 'data.daily_quests.quests')
        ->assertJsonPath('data.daily_quests.quests.0.progress', 0)
        ->assertJsonPath('data.daily_quests.all_clear.completed', false)
        ->assertJsonPath('data.daily_quests.resets_at', '2027-01-05T00:00:00Z')
        ->json('data.daily_quests.quests.*.key');

    expect($this->getJson('/api/v1/progression/me', guest())->json('data.daily_quests.quests.*.key'))->toBe($today);

    $this->travel(1)->days();
    expect($this->getJson('/api/v1/progression/me', guest())->json('data.daily_quests.quests.*.key'))->not->toBe($today);
});

test('every quest in rotation can be finished by playing, and pays once', function (int $day) {
    $this->travel($day)->days();
    $headers = guest();
    $keys = array_column(DailyQuestService::questsFor(Carbon::now('UTC')), 'key');

    $this->postJson("/api/v1/progression/quests/{$keys[0]}/claim", [], $headers)->assertStatus(409);
    $this->postJson('/api/v1/progression/quests/all_clear/claim', [], $headers)->assertStatus(409);

    questGrind($headers);
    $before = (int) PlayerProgression::query()->sole()->coins;
    $earned = 0;
    foreach ([...$keys, 'all_clear'] as $key) {
        $earned += $this->postJson("/api/v1/progression/quests/{$key}/claim", [], $headers)
            ->assertOk()->assertJsonPath('data.claimed', true)->json('data.coins_awarded');
    }
    $this->postJson("/api/v1/progression/quests/{$keys[0]}/claim", [], $headers)
        ->assertOk()->assertJsonPath('data.claimed', false)->assertJsonPath('data.coins_awarded', 0);

    expect($earned)->toBe(15 + 20 + 30 + DailyQuestService::ALL_CLEAR_COINS)
        ->and((int) PlayerProgression::query()->sole()->coins)->toBe($before + $earned);
    $this->getJson('/api/v1/progression/me', $headers)
        ->assertJsonPath('data.daily_quests.all_clear.claimed', true)
        ->assertJsonPath('data.daily_quests.quests.0.claimed', true);
})->with(range(0, 29));

test('a quest from another day cannot be claimed', function () {
    $headers = guest();
    questGrind($headers);
    $missing = collect(['poster_snipe', 'guild_gatekeeper', 'anime_blitz', 'blind_rank', 'seal_clash'])
        ->diff(array_column(DailyQuestService::questsFor(Carbon::now('UTC')), 'key'))->first();

    $this->postJson("/api/v1/progression/quests/{$missing}/claim", [], $headers)->assertStatus(409);

    $this->travel(1)->days();
    $this->postJson('/api/v1/progression/quests/all_clear/claim', [], $headers)->assertStatus(409);
});

test('a seven day streak earns a freeze, which covers one missed day', function () {
    $headers = guest();
    foreach (range(1, 7) as $day) {
        questRecord($headers, 'blind_rank', "d{$day}")->assertJsonPath('data.progression.current_streak', $day);
        $this->travel(1)->days();
    }
    $this->getJson('/api/v1/progression/me', $headers)->assertJsonPath('data.streak_freezes', 1);

    // Day 8 missed entirely.
    $this->travel(1)->days();
    $this->getJson('/api/v1/progression/me', $headers)->assertJsonPath('data.current_streak', 7);
    questRecord($headers, 'blind_rank', 'd9')
        ->assertJsonPath('data.progression.current_streak', 8)
        ->assertJsonPath('data.progression.streak_freezes', 0);

    // No freeze left: the next gap breaks it.
    $this->travel(2)->days();
    $this->getJson('/api/v1/progression/me', $headers)->assertJsonPath('data.current_streak', 0);
    questRecord($headers, 'blind_rank', 'd11')->assertJsonPath('data.progression.current_streak', 1);
});

test('a gap longer than the freezes breaks the streak and keeps them', function () {
    $headers = guest();
    questRecord($headers, 'blind_rank', 'a');
    PlayerProgression::query()->update(['current_streak' => 20, 'streak_freezes' => 1]);

    $this->travel(3)->days();
    questRecord($headers, 'blind_rank', 'b')
        ->assertJsonPath('data.progression.current_streak', 1)
        ->assertJsonPath('data.progression.streak_freezes', 1);
});

test('replaying one game all day stops paying in full', function () {
    $headers = guest();
    foreach (range(1, ProgressionService::FULL_REWARD_PLAYS) as $i) {
        $full = questRecord($headers, 'anime_blitz', "b{$i}");
    }
    $full->assertJsonPath('data.awarded.reduced', false);

    $capped = questRecord($headers, 'anime_blitz', 'extra')->assertJsonPath('data.awarded.reduced', true);
    expect($capped->json('data.awarded.xp'))->toBe(intdiv($full->json('data.awarded.xp'), 4));

    questRecord($headers, 'blind_rank', 'other')->assertJsonPath('data.awarded.reduced', false);
});
