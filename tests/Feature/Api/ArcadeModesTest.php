<?php

/*
 * Contract tests for Blind Rank 5, ChronoDrop, Poster Snipe and Character Wordle.
 */

use App\Models\Anime;
use App\Models\Character;
use App\Services\CharacterWordleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake();
    Http::preventStrayRequests();
    $this->freezeTime();
});

afterEach(fn () => Http::assertNothingSent());

const SNIPE_ANIME = ['id', 'title', 'title_english', 'image_url', 'type', 'episodes', 'score', 'year'];
const WORDLE_CHARACTER = ['id', 'name', 'image_url', 'anime'];
const WORDLE_RESULT = ['character_id', 'series', 'year', 'role', 'favorites'];

function snipeTarget(): Anime
{
    return Anime::factory()->create([
        'is_top' => true, 'title' => 'Shingeki no Kyojin', 'title_english' => 'Attack on Titan',
        'image_url' => 'https://cdn.example.test/1.jpg',
    ]);
}

/** @return array{Character, Character} the only eligible target, and a wrong guess */
function wordlePair(): array
{
    $target = Character::factory()
        ->for(Anime::factory()->state(['is_top' => true, 'title' => 'Frieren', 'year' => 2023]))
        ->create(['name' => 'Fern', 'role' => 'Main', 'favorites' => 500]);
    $other = Character::factory()
        ->for(Anime::factory()->state(['year' => 2016]))
        ->create(['role' => 'Supporting', 'favorites' => 900]);

    return [$target, $other];
}

it('requires a guest uuid on every new route', function (string $method, string $uri) {
    $this->json($method, $uri)->assertStatus(400)->assertExactJsonStructure(['message']);
})->with([
    ['GET', '/api/v1/arcade/blind-rank'],
    ['GET', '/api/v1/arcade/chrono-drop'],
    ['GET', '/api/v1/arcade/poster-snipe'],
    ['POST', '/api/v1/arcade/poster-snipe/guess'],
    ['GET', '/api/v1/arcade/character-wordle'],
    ['POST', '/api/v1/arcade/character-wordle/guess'],
]);

/* ------------------------------------------------------------ blind rank */

it('blind-rank returns 5 distinct lean anime by default', function () {
    Anime::factory()->count(8)->create();

    $response = $this->getJson('/api/v1/arcade/blind-rank', guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['*' => ['id', 'title', 'image_url']]])
        ->assertJsonCount(5, 'data');

    expect(array_unique($response->json('data.*.id')))->toHaveCount(5);
});

it('blind-rank returns 5 characters, keeping a null image_url', function () {
    Character::factory()->count(5)->create(['image_url' => null]);

    $this->getJson('/api/v1/arcade/blind-rank?type=characters', guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['*' => ['id', 'name', 'image_url']]])
        ->assertJsonCount(5, 'data')
        ->assertJsonPath('data.0.image_url', null);
});

it('blind-rank rejects an unknown type', function () {
    $this->getJson('/api/v1/arcade/blind-rank?type=manga', guest())
        ->assertUnprocessable()
        ->assertJsonValidationErrors('type');
});

/* ----------------------------------------------------------- chrono drop */

it('chrono-drop returns 25 anime that all have a year', function () {
    Anime::factory()->count(30)->create(['year' => 2020, 'season' => null]);
    Anime::factory()->count(10)->create(['year' => null]);

    $response = $this->getJson('/api/v1/arcade/chrono-drop', guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['*' => ['id', 'title', 'image_url', 'year', 'season']]])
        ->assertJsonCount(25, 'data')
        ->assertJsonPath('data.0.season', null);

    expect($response->json('data.*.year'))->each->toBe(2020);
});

it('chrono-drop returns an empty list without data', function () {
    $this->getJson('/api/v1/arcade/chrono-drop', guest())->assertOk()->assertExactJson(['data' => []]);
});

/* ---------------------------------------------------------- poster snipe */

it('poster-snipe hides the answer until finished', function () {
    snipeTarget();

    $response = $this->getJson('/api/v1/arcade/poster-snipe', guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['id', 'number', 'finished', 'correct', 'image_url', 'attempts_used', 'solved', 'answer', 'anime']])
        ->assertJsonPath('data.attempts_used', 0)
        ->assertJsonPath('data.solved', false)
        ->assertJsonPath('data.anime', null);

    expect($response->getContent())->not->toContain('Kyojin')->not->toContain('Titan');
});

it('poster-snipe gives every guest the same anime for a date', function () {
    Anime::factory()->count(10)->create(['is_top' => true]);

    $first = $this->getJson('/api/v1/arcade/poster-snipe', guest())->json('data.image_url');
    $second = $this->getJson('/api/v1/arcade/poster-snipe', guest())->json('data.image_url');

    expect($second)->toBe($first)
        ->and(DB::table('arcade_attempts')->distinct()->pluck('target_id'))->toHaveCount(1);
});

it('poster-snipe reveals the anime on a correct guess and then locks', function () {
    snipeTarget();
    $headers = guest();

    $this->postJson('/api/v1/arcade/poster-snipe/guess', ['guess' => 'attack on titan!'], $headers)
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['id', 'number', 'finished', 'correct', 'image_url', 'attempts_used', 'solved', 'answer' => SNIPE_ANIME, 'anime' => SNIPE_ANIME]])
        ->assertJsonPath('data.attempts_used', 1)
        ->assertJsonPath('data.solved', true);

    $this->postJson('/api/v1/arcade/poster-snipe/guess', ['guess' => 'x'], $headers)->assertUnprocessable();
    $this->getJson('/api/v1/arcade/poster-snipe', $headers)
        ->assertJsonPath('data.attempts_used', 1)
        ->assertJsonPath('data.anime.title', 'Shingeki no Kyojin');
});

it('poster-snipe allows six guesses, per guest and per date', function () {
    snipeTarget();
    $headers = guest();

    foreach (range(1, 6) as $n) {
        $this->postJson('/api/v1/arcade/poster-snipe/guess', ['guess' => 'wrong'], $headers)
            ->assertOk()
            ->assertJsonPath('data.attempts_used', $n)
            ->assertJsonPath('data.solved', false)
            ->assertJsonPath('data.anime.title', $n === 6 ? 'Shingeki no Kyojin' : null);
    }

    $this->postJson('/api/v1/arcade/poster-snipe/guess', ['guess' => 'wrong'], $headers)->assertUnprocessable();
    $this->getJson('/api/v1/arcade/poster-snipe', guest())->assertJsonPath('data.attempts_used', 0);

    $this->travel(1)->days();
    $this->getJson('/api/v1/arcade/poster-snipe', $headers)->assertJsonPath('data.attempts_used', 0);
});

it('poster-snipe requires a guess', function () {
    $this->postJson('/api/v1/arcade/poster-snipe/guess', [], guest())
        ->assertUnprocessable()
        ->assertJsonValidationErrors('guess');
});

it('poster-snipe returns 503 without a pool', function () {
    $this->getJson('/api/v1/arcade/poster-snipe', guest())->assertStatus(503);
});

/* ------------------------------------------------------ character wordle */

it('character-wordle starts with no result and no character', function () {
    wordlePair();

    $this->getJson('/api/v1/arcade/character-wordle', guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['attempts_used', 'solved', 'result', 'character']])
        ->assertJsonPath('data.attempts_used', 0)
        ->assertJsonPath('data.result', null)
        ->assertJsonPath('data.character', null);
});

it('character-wordle evaluates a wrong guess against the target', function () {
    [, $other] = wordlePair();

    $this->postJson('/api/v1/arcade/character-wordle/guess', ['character_id' => $other->id], guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['attempts_used', 'solved', 'result' => WORDLE_RESULT, 'character']])
        ->assertJsonPath('data.result.character_id', $other->id)
        ->assertJsonPath('data.result.series', 'miss')
        ->assertJsonPath('data.result.year', 'higher')
        ->assertJsonPath('data.result.role', 'miss')
        ->assertJsonPath('data.result.favorites', 'lower')
        ->assertJsonPath('data.character', null);
});

it('character-wordle reveals the character when solved, then locks', function () {
    [$target] = wordlePair();
    $headers = guest();

    $this->postJson('/api/v1/arcade/character-wordle/guess', ['character_id' => $target->id], $headers)
        ->assertOk()
        ->assertExactJsonStructure(['data' => [
            'attempts_used', 'solved', 'result' => WORDLE_RESULT, 'character' => WORDLE_CHARACTER,
        ]])
        ->assertJsonPath('data.solved', true)
        ->assertJsonPath('data.result.series', 'match')
        ->assertJsonPath('data.result.year', 'match')
        ->assertJsonPath('data.result.favorites', 'match')
        ->assertJsonPath('data.character.anime', 'Frieren');

    $this->postJson('/api/v1/arcade/character-wordle/guess', ['character_id' => $target->id], $headers)
        ->assertUnprocessable();
    $this->getJson('/api/v1/arcade/character-wordle', $headers)->assertJsonPath('data.character.name', 'Fern');
});

it('character-wordle reveals the character after the sixth miss', function () {
    [, $other] = wordlePair();
    $headers = guest();

    foreach (range(1, 6) as $n) {
        $this->postJson('/api/v1/arcade/character-wordle/guess', ['character_id' => $other->id], $headers)
            ->assertOk()
            ->assertJsonPath('data.attempts_used', $n)
            ->assertJsonPath('data.character.name', $n === 6 ? 'Fern' : null);
    }

    $this->postJson('/api/v1/arcade/character-wordle/guess', ['character_id' => $other->id], $headers)
        ->assertUnprocessable();
});

it('character-wordle returns null for year and role when data is missing', function () {
    $target = Character::factory()->for(Anime::factory()->state(['year' => 2020]))->create();
    $guess = Character::factory()->for(Anime::factory()->state(['year' => null]))->create(['role' => null]);

    $result = app(CharacterWordleService::class)->compare($guess, $target);

    expect($result['year'])->toBeNull()->and($result['role'])->toBeNull();
});

it('character-wordle rejects an unknown character without using a guess', function () {
    wordlePair();
    $headers = guest();

    $this->postJson('/api/v1/arcade/character-wordle/guess', ['character_id' => 999999], $headers)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('character_id');

    $this->getJson('/api/v1/arcade/character-wordle', $headers)->assertJsonPath('data.attempts_used', 0);
});

it('poster-snipe practice rounds are separate from the daily attempt', function () {
    Anime::factory()->count(3)->create(['is_top' => true]);
    $headers = guest();

    $this->postJson('/api/v1/arcade/poster-snipe/guess', ['guess' => '', 'round' => 1], $headers)
        ->assertOk()
        ->assertJsonPath('data.correct', false)
        ->assertJsonPath('data.attempts_used', 1);

    $this->getJson('/api/v1/arcade/poster-snipe', $headers)->assertJsonPath('data.attempts_used', 0);
    $this->getJson('/api/v1/arcade/poster-snipe?round=1', $headers)->assertJsonPath('data.attempts_used', 1);
});
