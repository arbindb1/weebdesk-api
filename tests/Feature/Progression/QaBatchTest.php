<?php

use App\Models\Anime;
use App\Models\PlayerProgression;
use App\Models\WyrPrompt;
use App\Services\PosterSnipeMatchService;
use App\Services\ProgressionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function qaPlayer(): array
{
    return ['X-Guest-UUID' => (string) Str::uuid()];
}

function qaMatch(string $source, string $key = 'qa-1'): array
{
    return ['source' => $source, 'won' => true, 'score' => 500, 'rounds_played' => 5, 'idempotency_key' => $key];
}

function qaPrompt(): WyrPrompt
{
    return WyrPrompt::query()->create(['category' => 'TEST', 'option_a' => 'A', 'option_b' => 'B']);
}

test('a poster snipe answer is shown in English and accepts alias guesses', function () {
    $anime = Anime::factory()->create([
        'title' => 'Shingeki no Kyojin', 'title_english' => 'Attack on Titan',
        'aliases' => ['Titan Show'], 'is_top' => true, 'image_url' => 'https://example.test/p.jpg',
    ]);

    $this->postJson('/api/v1/arcade/poster-snipe/guess', ['guess' => 'titan show'], qaPlayer())
        ->assertOk()
        ->assertJsonPath('data.correct', true)
        ->assertJsonPath('data.answer.title', 'Attack on Titan')
        ->assertJsonPath('data.answer.display_title', 'Attack on Titan')
        ->assertJsonPath('data.answer.title_romaji', $anime->title);
});

test('anime imposter rooms accept player_name and the older nickname keys', function () {
    $this->postJson('/api/v1/arcade/imposter/rooms', ['player_name' => 'Rin'], qaPlayer())
        ->assertCreated()->assertJsonPath('data.players.0.name', 'Rin');

    $code = $this->postJson('/api/v1/arcade/imposter/rooms', ['nickname' => 'Len', 'clue_rounds' => 1, 'imposter_hint' => true], qaPlayer())
        ->assertCreated()
        ->assertJsonPath('data.players.0.name', 'Len')
        ->assertJsonPath('data.clue_cycles', 1)
        ->assertJsonPath('data.imposter_hint_enabled', true)
        ->json('data.code');

    $this->postJson("/api/v1/arcade/imposter/rooms/{$code}/join", ['nickname' => 'Kai'], qaPlayer())
        ->assertOk()->assertJsonPath('data.players.1.name', 'Kai');

    $this->postJson('/api/v1/arcade/imposter/rooms', ['player_name' => ''], qaPlayer())
        ->assertStatus(422)->assertJsonValidationErrors('player_name');
});

test('a level 1 player cannot equip a higher license tier', function () {
    $headers = qaPlayer();

    $this->putJson('/api/v1/progression/license-tier', ['tier' => 'Monarch'], $headers)
        ->assertForbidden()
        ->assertJsonPath('required_level', 50)
        ->assertJsonPath('current_level', 1);
    $this->putJson('/api/v1/progression/license-tier', ['tier' => 'D-Rank'], $headers)
        ->assertForbidden()->assertJsonPath('required_level', 5);
    $this->putJson('/api/v1/progression/license-tier', ['tier' => 'SSS'], $headers)->assertStatus(422);
    $this->putJson('/api/v1/progression/license-tier', ['tier' => 'E-Rank'], $headers)->assertOk();
});

test('an unlocked license tier can be equipped', function () {
    $headers = qaPlayer();
    $this->getJson('/api/v1/progression/me', $headers)->assertOk()
        ->assertJsonPath('data.license_tier', 'E-Rank')
        ->assertJsonPath('data.license_tiers.C-Rank', 10);

    // Exactly level 10.
    $xp = array_sum(array_map(ProgressionService::xpForLevel(...), range(1, 9)));
    PlayerProgression::query()->update(['xp' => $xp]);

    $this->putJson('/api/v1/progression/license-tier', ['tier' => 'C-Rank'], $headers)->assertOk();
    $this->putJson('/api/v1/progression/license-tier', ['tier' => 'B-Rank'], $headers)
        ->assertForbidden()->assertJsonPath('required_level', 17);
    $this->getJson('/api/v1/progression/me', $headers)->assertJsonPath('data.license_tier', 'C-Rank');
});

test('played_today lists only what was actually finished today', function () {
    $headers = qaPlayer();
    $this->getJson('/api/v1/progression/me', $headers)->assertJsonPath('data.played_today', []);

    foreach (['guild_gatekeeper', 'keep_bench_cut'] as $source) {
        $this->postJson('/api/v1/progression/record-match', qaMatch($source, $source), $headers)->assertOk();
    }
    $this->getJson('/api/v1/progression/me', $headers)
        ->assertJsonPath('data.played_today', ['guild_gatekeeper', 'keep_bench_cut']);

    $this->travel(1)->days();
    $this->getJson('/api/v1/progression/me', $headers)->assertJsonPath('data.played_today', []);
});

test('opinion games keep the streak but give no xp', function (string $source) {
    $this->postJson('/api/v1/progression/record-match', qaMatch($source), qaPlayer())
        ->assertOk()
        ->assertJsonPath('data.awarded.xp', 0)
        ->assertJsonPath('data.awarded.streak_bonus_xp', 0)
        ->assertJsonPath('data.progression.xp', 0)
        ->assertJsonPath('data.progression.level', 1)
        ->assertJsonPath('data.progression.current_streak', 1);
})->with(ProgressionService::NON_XP_SOURCES);

test('a vote starts the streak once and leaves the daily xp bonus for a real match', function () {
    $headers = qaPlayer();
    $prompt = qaPrompt();

    foreach (range(1, 2) as $ignored) {
        $this->postJson('/api/v1/arcade/would-you-rather/vote', ['prompt_id' => $prompt->id, 'choice' => 'a'], $headers)->assertOk();
    }

    $this->getJson('/api/v1/progression/me', $headers)
        ->assertJsonPath('data.current_streak', 1)
        ->assertJsonPath('data.xp', 0)
        ->assertJsonPath('data.games_played', 0)
        ->assertJsonPath('data.played_today', ['would_you_rather'])
        ->assertJsonCount(1, 'data.recent_transactions');

    $this->postJson('/api/v1/progression/record-match', qaMatch('poster_snipe'), $headers)
        ->assertJsonPath('data.awarded.streak_bonus_xp', 25)
        ->assertJsonPath('data.progression.current_streak', 1);
});

test('the streak grows on consecutive days and reads 0 once broken', function () {
    $headers = qaPlayer();
    $this->travelTo(now('UTC')->startOfDay()->addHours(12));

    $this->postJson('/api/v1/progression/record-match', qaMatch('blind_rank', 'd1'), $headers)
        ->assertJsonPath('data.progression.current_streak', 1);
    $this->travel(1)->days();
    $this->postJson('/api/v1/progression/record-match', qaMatch('anime_blitz', 'd2'), $headers)
        ->assertJsonPath('data.progression.current_streak', 2)
        ->assertJsonPath('data.awarded.streak_bonus_xp', 35);
    $this->travel(1)->days();
    $this->getJson('/api/v1/progression/me', $headers)->assertJsonPath('data.current_streak', 2);
    $this->travel(1)->days();
    $this->getJson('/api/v1/progression/me', $headers)
        ->assertJsonPath('data.current_streak', 0)
        ->assertJsonPath('data.longest_streak', 2);
});

test('poster snipe pvp options are named in English', function () {
    foreach (range(1, 8) as $i) {
        Anime::factory()->create([
            'title' => "Romaji {$i}", 'title_english' => "English {$i}",
            'popularity' => $i, 'image_url' => "https://example.test/{$i}.jpg",
        ]);
    }
    $deck = new ReflectionMethod(PosterSnipeMatchService::class, 'buildDeck');
    $option = $deck->invoke(app(PosterSnipeMatchService::class), 5)[0]['options'][0];

    expect($option['title'])->toStartWith('English ')
        ->and($option['display_title'])->toBe($option['title'])
        ->and($option['title_romaji'])->toStartWith('Romaji ');
});
