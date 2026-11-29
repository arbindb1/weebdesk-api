<?php

use App\Console\Commands\SyncAnimeThemes;
use App\Models\Anime;
use App\Models\Character;
use App\Models\DailyDropAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

// No request may reach an external API or R2.
beforeEach(function () {
    Http::fake();
    Http::preventStrayRequests();
});

afterEach(fn () => Http::assertNothingSent());

const THEME_URL = 'https://a.animethemes.moe/ShingekiNoKyojin-OP1.ogg';

function themedAnime(array $attributes = []): Anime
{
    return Anime::factory()->create($attributes + [
        'is_top' => true,
        'title' => 'Shingeki no Kyojin',
        'title_english' => 'Attack on Titan',
        'theme_audio_url' => THEME_URL,
    ]);
}

it('rejects daily drop requests without a valid guest uuid', function () {
    $this->getJson('/api/v1/arcade/daily-drop')->assertStatus(400);
});

it('serves the same pick all day without revealing the title', function () {
    themedAnime();
    $headers = guest();

    $first = $this->getJson('/api/v1/arcade/daily-drop', $headers)->assertOk();
    $second = $this->getJson('/api/v1/arcade/daily-drop', $headers)->assertOk();

    expect($second->json('data'))->toBe($first->json('data'))
        ->and($first->json('data.answer'))->toBeNull()
        ->and($first->getContent())->not->toContain('Kyojin')
        ->and($first->getContent())->not->toContain('Attack on Titan');
});

it('cuts 1s, 2s and 4s clips from the opening theme and keeps six guesses', function () {
    themedAnime(['episodes' => 25]);

    $data = $this->getJson('/api/v1/arcade/daily-drop', guest())->assertOk()->json('data');
    $urls = array_unique(array_column($data['clips'], 'url'));

    expect(array_column($data['clips'], 'duration_ms'))->toBe([1000, 2000, 4000])
        ->and($urls)->toHaveCount(1)
        ->and($urls[0])->toContain('/api/v1/arcade/daily-drop/audio/')
        ->and($urls[0])->toContain('signature=')
        ->and(array_column($data['clues'], 'label'))->toBe(['Format', 'Title', 'Zoomed cover'])
        ->and($data['clues'][0]['value'])->toBe('TV · 25 eps')
        ->and($data['max_guesses'])->toBe(6);
});

it('redirects a signed clip url to the theme file and rejects tampered ones', function () {
    themedAnime();

    $url = $this->getJson('/api/v1/arcade/daily-drop', guest())->json('data.clips.0.url');

    $this->get($url)->assertRedirect(THEME_URL);
    $this->get(str_replace('signature=', 'signature=x', $url))->assertForbidden();
});

it('falls back to six picture and text clues when no audio exists', function () {
    $anime = Anime::factory()->create([
        'is_top' => true, 'title' => 'Mob Psycho 100', 'score' => 8.6, 'season' => 'summer', 'year' => 2016,
    ]);
    Character::factory()->for($anime)->create(['name' => 'Shigeo Kageyama', 'favorites' => 900]);

    $data = $this->getJson('/api/v1/arcade/daily-drop', guest())->assertOk()->json('data');

    expect($data['clips'])->toBe([])
        ->and(array_column($data['clues'], 'label'))->toBe(['Format', 'Aired', 'Score', 'Title', 'Main character', 'Zoomed cover'])
        ->and(array_column($data['clues'], 'value', 'label'))->toMatchArray([
            'Aired' => 'Summer 2016',
            'Score' => '8.5 – 9.0',
            'Title' => '___ ______ ___',
            'Main character' => 'Shigeo Kageyama',
        ])
        ->and($data['max_guesses'])->toBe(6);
});

it('prefers anime that have opening audio', function () {
    Anime::factory()->count(5)->create(['is_top' => true]);
    $themed = themedAnime();

    $this->getJson('/api/v1/arcade/daily-drop', guest())->assertOk();

    expect(DailyDropAttempt::first()->anime_id)->toBe($themed->id);
});

it('accepts the english title and reveals the answer', function () {
    themedAnime();

    $this->postJson('/api/v1/arcade/daily-drop/guess', ['guess' => 'attack on titan!', 'attempt' => 1], guest())
        ->assertOk()
        ->assertJsonPath('data.correct', true)
        ->assertJsonPath('data.finished', true)
        ->assertJsonPath('data.answer.title', 'Shingeki no Kyojin');
});

it('counts a skip as a wrong guess', function () {
    themedAnime();

    $this->postJson('/api/v1/arcade/daily-drop/guess', ['guess' => '', 'skipped' => true], guest())
        ->assertOk()
        ->assertJsonPath('data.correct', false)
        ->assertJsonPath('data.guesses_used', 1)
        ->assertJsonPath('data.answer', null);
});

it('reveals the answer on the last wrong guess, then locks out', function () {
    $anime = themedAnime(['episodes' => 25]);
    $attempt = DailyDropAttempt::factory()->create(['anime_id' => $anime->id, 'guesses_used' => 5]);
    $headers = ['X-Guest-UUID' => $attempt->guest_uuid];

    $this->postJson('/api/v1/arcade/daily-drop/guess', ['guess' => 'wrong'], $headers)
        ->assertOk()
        ->assertJsonPath('data.correct', false)
        ->assertJsonPath('data.finished', true)
        ->assertJsonPath('data.answer.title', 'Shingeki no Kyojin');

    $this->postJson('/api/v1/arcade/daily-drop/guess', ['guess' => 'again'], $headers)->assertStatus(422);
});

it('picks the first opening audio from an AnimeThemes payload', function () {
    $payload = ['anime' => [[
        'animethemes' => [
            ['type' => 'ED', 'sequence' => 1, 'animethemeentries' => [['videos' => [['audio' => ['link' => 'ed.ogg']]]]]],
            ['type' => 'OP', 'sequence' => 2, 'animethemeentries' => [['videos' => [['audio' => ['link' => 'op2.ogg']]]]]],
            ['type' => 'OP', 'sequence' => 1, 'animethemeentries' => [['videos' => [['audio' => ['link' => 'op1.ogg']]]]]],
        ],
    ]]];

    expect(SyncAnimeThemes::firstOpeningAudio($payload))->toBe('op1.ogg')
        ->and(SyncAnimeThemes::firstOpeningAudio(['anime' => []]))->toBeNull();
});
