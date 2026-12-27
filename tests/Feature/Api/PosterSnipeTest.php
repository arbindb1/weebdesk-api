<?php

/*
 * Contract tests for Poster Snipe.
 */

use App\Models\Anime;
use App\Models\Character;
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

const SNIPE_ANIME = ['id', 'title', 'title_english', 'title_japanese', 'title_romaji', 'image_url', 'type', 'episodes', 'score', 'year', 'display_title'];

function snipeTarget(): Anime
{
    return Anime::factory()->create([
        'is_top' => true, 'title' => 'Shingeki no Kyojin', 'title_english' => 'Attack on Titan',
        'image_url' => 'https://cdn.example.test/1.jpg',
    ]);
}

it('poster-snipe requires a guest uuid', function (string $method, string $uri) {
    $this->json($method, $uri)->assertStatus(400)->assertExactJsonStructure(['message']);
})->with([
    ['GET', '/api/v1/arcade/poster-snipe'],
    ['POST', '/api/v1/arcade/poster-snipe/guess'],
    ['POST', '/api/v1/arcade/poster-snipe/skip'],
    ['GET', '/api/v1/arcade/poster-snipe/catalog'],
]);

it('poster-snipe hides the answer until finished', function () {
    snipeTarget();

    $response = $this->getJson('/api/v1/arcade/poster-snipe', guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['id', 'number', 'finished', 'correct', 'image_url', 'attempts_used', 'solved', 'unlocked_hints', 'answer', 'anime']])
        ->assertJsonPath('data.attempts_used', 0)
        ->assertJsonPath('data.solved', false)
        ->assertJsonPath('data.unlocked_hints', [])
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
        ->assertJsonStructure(['data' => ['id', 'number', 'finished', 'correct', 'image_url', 'attempts_used', 'solved', 'unlocked_hints', 'answer' => SNIPE_ANIME, 'anime' => SNIPE_ANIME]])
        ->assertJsonCount(1, 'data.unlocked_hints')
        ->assertJsonPath('data.attempts_used', 1)
        ->assertJsonPath('data.solved', true);

    $this->postJson('/api/v1/arcade/poster-snipe/guess', ['guess' => 'x'], $headers)->assertUnprocessable();
    $this->getJson('/api/v1/arcade/poster-snipe', $headers)
        ->assertJsonPath('data.attempts_used', 1)
        ->assertJsonPath('data.anime.title', 'Attack on Titan');
});

it('poster-snipe allows six guesses, per guest and per date', function () {
    snipeTarget();
    $headers = guest();

    foreach (range(1, 6) as $n) {
        $this->postJson('/api/v1/arcade/poster-snipe/guess', ['guess' => 'wrong'], $headers)
            ->assertOk()
            ->assertJsonPath('data.attempts_used', $n)
            ->assertJsonPath('data.solved', false)
            ->assertJsonPath('data.anime.title', $n === 6 ? 'Attack on Titan' : null);
    }

    $this->postJson('/api/v1/arcade/poster-snipe/guess', ['guess' => 'wrong'], $headers)->assertUnprocessable();
    $this->getJson('/api/v1/arcade/poster-snipe', guest())->assertJsonPath('data.attempts_used', 0);

    $this->travel(1)->days();
    $this->getJson('/api/v1/arcade/poster-snipe', $headers)->assertJsonPath('data.attempts_used', 0);
});

it('poster-snipe unlocks one hint per wrong guess, up to five, without leaking the title', function () {
    $anime = snipeTarget();
    $anime->update([
        'abstract_hint' => 'Humanity hides behind walls from every titan.',
        'year' => 2013, 'season' => 'spring', 'episodes' => 25,
        'genres' => ['Action', 'Drama', 'Fantasy'], 'studios' => ['Wit Studio'],
    ]);
    Character::factory()->for($anime)->create(['name' => 'Mikasa Ackerman', 'favorites' => 900]);
    Character::factory()->for($anime)->create(['name' => 'Armin Arlert', 'favorites' => 100]);
    $headers = guest();
    $tiers = [
        'Humanity hides behind walls from every _____.',
        '2013 · Action, Drama',
        'Wit Studio · 25 eps',
        'Top character: Mikasa Ackerman',
        'A_____ __ _____ (6, 2, 5 letters)',
    ];

    $this->getJson('/api/v1/arcade/poster-snipe', $headers)->assertJsonPath('data.unlocked_hints', []);

    foreach (range(1, 6) as $n) {
        $unlocked = array_slice($tiers, 0, min($n, 5));

        $response = $this->postJson('/api/v1/arcade/poster-snipe/guess', ['guess' => 'wrong'], $headers)
            ->assertOk()
            ->assertJsonPath('data.unlocked_hints', $unlocked);

        if ($n < 6) {
            expect($response->getContent())->not->toContain('Kyojin')->not->toContain('Titan');
        }

        $this->getJson('/api/v1/arcade/poster-snipe', $headers)->assertJsonPath('data.unlocked_hints', $unlocked);
    }
});

it('poster-snipe hints fall back cleanly when data is missing', function () {
    snipeTarget()->update(['title_english' => null, 'type' => null, 'score' => null]);
    $headers = guest();

    foreach (range(1, 4) as $n) {
        $this->postJson('/api/v1/arcade/poster-snipe/guess', ['guess' => ''], $headers)->assertOk();
    }

    $this->postJson('/api/v1/arcade/poster-snipe/guess', ['guess' => ''], $headers)
        ->assertJsonPath('data.unlocked_hints', [
            'A story that is hard to put into words.',
            'Unknown year · Unknown genres',
            'Unknown studio · Unknown episode count',
            'Unrated on MAL · Unknown season',
            'S_______ __ ______ (8, 2, 6 letters)',
        ]);
});

it('poster-snipe never names a character that gives the title away', function () {
    $anime = snipeTarget();
    $anime->update(['score' => 9.0, 'season' => 'spring', 'genres' => ['Action']]);
    Character::factory()->for($anime)->create(['name' => 'Titan Founder']);
    $headers = guest();

    foreach (range(1, 3) as $n) {
        $this->postJson('/api/v1/arcade/poster-snipe/guess', ['guess' => 'wrong'], $headers)->assertOk();
    }

    $this->postJson('/api/v1/arcade/poster-snipe/guess', ['guess' => 'wrong'], $headers)
        ->assertJsonPath('data.unlocked_hints.0', 'Somebody is about to throw the first punch.')
        ->assertJsonPath('data.unlocked_hints.3', 'MAL score 8.5+ · Spring season');
});

it('poster-snipe requires a guess', function () {
    $this->postJson('/api/v1/arcade/poster-snipe/guess', [], guest())
        ->assertUnprocessable()
        ->assertJsonValidationErrors('guess');
});

it('poster-snipe returns 503 without a pool', function () {
    $this->getJson('/api/v1/arcade/poster-snipe', guest())->assertStatus(503);
});

it('poster-snipe skip advances one attempt and one hint until the puzzle locks', function () {
    snipeTarget()->update(['abstract_hint' => 'Fans call it AoT.']);
    $headers = guest();

    foreach (range(1, 6) as $n) {
        $response = $this->postJson('/api/v1/arcade/poster-snipe/skip', [], $headers)
            ->assertOk()
            ->assertJsonPath('data.correct', false)
            ->assertJsonPath('data.attempts_used', $n)
            ->assertJsonPath('data.finished', $n === 6)
            ->assertJsonPath('data.unlocked_hints.0', 'Fans call it _____.')
            ->assertJsonCount(min($n, 5), 'data.unlocked_hints')
            ->assertJsonPath('data.anime.title', $n === 6 ? 'Attack on Titan' : null);

        if ($n < 6) {
            $response->assertJsonPath('data.answer', null);
            expect($response->getContent())->not->toContain('Kyojin')->not->toContain('Titan')->not->toContain('AoT');
        }
    }

    $this->postJson('/api/v1/arcade/poster-snipe/skip', [], $headers)->assertUnprocessable();
});

it('poster-snipe skip respects practice rounds and validates them', function () {
    snipeTarget();
    $headers = guest();

    $this->postJson('/api/v1/arcade/poster-snipe/skip', ['round' => 2], $headers)->assertJsonPath('data.attempts_used', 1);
    $this->getJson('/api/v1/arcade/poster-snipe', $headers)->assertJsonPath('data.attempts_used', 0);
    $this->postJson('/api/v1/arcade/poster-snipe/skip', ['round' => 201], $headers)->assertJsonValidationErrors('round');
});

it('poster-snipe catalog lists titles and aliases without images or answer flags', function () {
    $titan = snipeTarget();
    $plain = Anime::factory()->create(['title' => 'Mushishi', 'title_english' => null, 'is_top' => false, 'image_url' => null]);

    $this->getJson('/api/v1/arcade/poster-snipe/catalog', guest())
        ->assertOk()
        ->assertExactJson(['data' => [
            ['id' => $plain->id, 'title' => 'Mushishi', 'display_title' => 'Mushishi', 'title_english' => 'Mushishi', 'title_japanese' => 'Mushishi', 'title_romaji' => 'Mushishi', 'aliases' => []],
            ['id' => $titan->id, 'title' => 'Shingeki no Kyojin', 'display_title' => 'Attack on Titan', 'title_english' => 'Attack on Titan', 'title_japanese' => 'Shingeki no Kyojin', 'title_romaji' => 'Shingeki no Kyojin', 'aliases' => ['Attack on Titan', 'AoT', 'SnK']],
        ]]);
});

it('poster-snipe catalog is cached, but never while empty', function () {
    $this->getJson('/api/v1/arcade/poster-snipe/catalog', guest())->assertOk()->assertExactJson(['data' => []]);

    snipeTarget();
    $this->getJson('/api/v1/arcade/poster-snipe/catalog', guest())->assertJsonCount(1, 'data');

    Anime::factory()->create();
    $this->getJson('/api/v1/arcade/poster-snipe/catalog', guest())->assertJsonCount(1, 'data');

    $this->travel(61)->minutes();
    $this->getJson('/api/v1/arcade/poster-snipe/catalog', guest())->assertJsonCount(2, 'data');
});

it('poster-snipe only picks anime with a real poster', function (bool $isTop) {
    foreach ([null, '', 'https://cdn.myanimelist.net/images/qm_50.gif', 'https://s4.anilist.co/file/anilistcdn/media/anime/cover/medium/default.jpg'] as $url) {
        Anime::factory()->create(['is_top' => true, 'image_url' => $url]);
    }
    Anime::factory()->create(['is_top' => $isTop, 'image_url' => 'https://cdn.example.test/real.jpg']);

    foreach (range(0, 5) as $round) {
        $this->getJson("/api/v1/arcade/poster-snipe?round={$round}", guest())
            ->assertJsonPath('data.image_url', 'https://cdn.example.test/real.jpg');
    }
})->with(['a top anime has the poster' => true, 'no top anime has a poster' => false]);

it('poster-snipe giveaway never spells out a one-letter title', function () {
    snipeTarget()->update(['title' => 'K', 'title_english' => null]);
    $headers = guest();

    foreach (range(1, 4) as $n) {
        $this->postJson('/api/v1/arcade/poster-snipe/skip', [], $headers)->assertOk();
    }

    $this->postJson('/api/v1/arcade/poster-snipe/skip', [], $headers)
        ->assertJsonPath('data.unlocked_hints.4', '_ (1 letter)');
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
