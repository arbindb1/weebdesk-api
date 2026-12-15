<?php

/*
 * Contract tests for Blind Rank 5, ChronoDrop and Character Wordle.
 */

use App\Models\Anime;
use App\Models\Character;
use App\Services\CharacterWordleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake();
    Http::preventStrayRequests();
    $this->freezeTime();
});

afterEach(fn () => Http::assertNothingSent());

const WORDLE_CHARACTER = ['id', 'name', 'image_url', 'anime'];
const WORDLE_RESULT = ['character_id', 'series', 'year', 'role', 'favorites'];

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
    ['GET', '/api/v1/arcade/character-wordle'],
    ['POST', '/api/v1/arcade/character-wordle/guess'],
]);

/* ------------------------------------------------------------ blind rank */

it('blind-rank returns 5 distinct lean anime by default', function () {
    Anime::factory()->count(8)->create();

    $response = $this->getJson('/api/v1/arcade/blind-rank', guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['*' => ['id', 'title', 'title_english', 'title_japanese', 'title_romaji', 'image_url']]])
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
        ->assertExactJsonStructure(['data' => ['*' => ['id', 'title', 'title_english', 'title_japanese', 'title_romaji', 'image_url', 'year', 'season']]])
        ->assertJsonCount(25, 'data')
        ->assertJsonPath('data.0.season', null);

    expect($response->json('data.*.year'))->each->toBe(2020);
});

it('chrono-drop returns an empty list without data', function () {
    $this->getJson('/api/v1/arcade/chrono-drop', guest())->assertOk()->assertExactJson(['data' => []]);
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
