<?php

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

it('rejects daily drop requests without a valid guest uuid', function () {
    $this->getJson('/api/v1/arcade/daily-drop')->assertStatus(400);
});

it('serves the same pick to the same guest all day without revealing the title', function () {
    Anime::factory()->create(['is_top' => true, 'title' => 'Attack on Titan']);
    $headers = guest();

    $first = $this->getJson('/api/v1/arcade/daily-drop', $headers)->assertOk();
    $second = $this->getJson('/api/v1/arcade/daily-drop', $headers)->assertOk();

    expect($first->json('data.guesses_used'))->toBe(0)
        ->and($second->json('data'))->toBe($first->json('data'))
        ->and($first->json('data'))->not->toHaveKey('anime');
});

it('accepts a correct guess and reveals the anime', function () {
    Anime::factory()->create(['is_top' => true, 'title' => 'Attack on Titan']);
    $headers = guest();

    $response = $this->postJson('/api/v1/arcade/daily-drop/guess', ['guess' => 'Attack on Titan'], $headers)
        ->assertOk();

    expect($response->json('data.correct'))->toBeTrue()
        ->and($response->json('data.solved'))->toBeTrue()
        ->and($response->json('data.finished'))->toBeTrue()
        ->and($response->json('data.anime.title'))->toBe('Attack on Titan');
});

it('reveals progressively more clue fields as guesses are used', function () {
    Anime::factory()->create(['is_top' => true, 'title' => 'Attack on Titan', 'type' => 'TV']);
    $headers = guest();

    $this->getJson('/api/v1/arcade/daily-drop', $headers)->assertJson(['data' => ['clue' => []]]);

    $this->postJson('/api/v1/arcade/daily-drop/guess', ['guess' => 'wrong'], $headers)->assertOk();

    $this->getJson('/api/v1/arcade/daily-drop', $headers)
        ->assertJson(['data' => ['guesses_used' => 1, 'clue' => ['type' => 'TV']]]);
});

it('locks out further guesses once finished', function () {
    $anime = Anime::factory()->create(['is_top' => true]);
    $attempt = DailyDropAttempt::factory()->create([
        'anime_id' => $anime->id,
        'guesses_used' => 6,
    ]);

    $this->postJson('/api/v1/arcade/daily-drop/guess', ['guess' => 'anything'], ['X-Guest-UUID' => $attempt->guest_uuid])
        ->assertStatus(422);
});

/** A pool anime with every R2 asset, plus two characters with silhouettes. */
function animeWithMedia(): Anime
{
    $anime = Anime::factory()->create([
        'is_top' => true,
        'title' => 'Attack on Titan',
        'r2_audio_1s' => 'audio/7_1s.mp3',
        'r2_audio_2s' => 'audio/7_2s.mp3',
        'r2_audio_4s' => 'audio/7_4s.mp3',
        'r2_frame_url' => 'frames/7.webp?v=2',
    ]);

    Character::factory()->for($anime)->create(['favorites' => 10, 'r2_silhouette_url' => 'silhouettes/1.png']);
    Character::factory()->for($anime)->create(['favorites' => 90, 'r2_silhouette_url' => 'silhouettes/2.png']);
    Character::factory()->for($anime)->create(['favorites' => 500, 'r2_silhouette_url' => null]);

    return $anime;
}

function noMedia(): array
{
    return [
        'audio_1s' => null,
        'audio_2s' => null,
        'audio_4s' => null,
        'frame_url' => null,
        'silhouette_url' => null,
    ];
}

it('unlocks R2 media one clue per wrong guess alongside the text clues', function () {
    config(['filesystems.disks.r2.url' => 'https://media.example.test/']);
    animeWithMedia();
    $headers = guest();
    $media = noMedia();

    $this->getJson('/api/v1/arcade/daily-drop', $headers)
        ->assertOk()
        ->assertJsonPath('data.media', $media);

    $unlocks = [
        'audio_1s' => 'audio/7_1s.mp3',
        'audio_2s' => 'audio/7_2s.mp3',
        'audio_4s' => 'audio/7_4s.mp3',
        'frame_url' => 'frames/7.webp?v=2',
        'silhouette_url' => 'silhouettes/2.png',
    ];

    foreach ($unlocks as $clue => $key) {
        $media[$clue] = "https://media.example.test/{$key}";

        $guess = $this->postJson('/api/v1/arcade/daily-drop/guess', ['guess' => 'wrong'], $headers)
            ->assertOk()
            ->assertJsonPath('data.media', $media)
            ->assertJsonPath('data.clue.type', 'TV')
            ->assertJsonMissingPath('data.anime');

        $show = $this->getJson('/api/v1/arcade/daily-drop', $headers)
            ->assertOk()
            ->assertJsonPath('data.media', $media)
            ->assertJsonMissingPath('data.anime');

        expect($guess->getContent().$show->getContent())->not->toContain('Attack on Titan');
    }
});

it('returns the exact daily drop structure', function () {
    animeWithMedia();

    $response = $this->getJson('/api/v1/arcade/daily-drop', guest())->assertOk();

    expect(array_keys($response->json()))->toBe(['data'])
        ->and(array_keys($response->json('data')))->toBe([
            'date', 'guesses_used', 'max_guesses', 'solved', 'finished', 'correct', 'clue', 'media',
        ])
        ->and(array_keys($response->json('data.media')))->toBe(array_keys(noMedia()));
});

it('falls back to text clues when assets are missing', function () {
    config(['filesystems.disks.r2.url' => 'https://media.example.test']);
    $anime = Anime::factory()->create(['is_top' => true]);
    $attempt = DailyDropAttempt::factory()->create(['anime_id' => $anime->id, 'guesses_used' => 5]);

    $this->getJson('/api/v1/arcade/daily-drop', ['X-Guest-UUID' => $attempt->guest_uuid])
        ->assertOk()
        ->assertJsonPath('data.media', noMedia())
        ->assertJsonPath('data.clue.type', 'TV')
        ->assertJsonPath('data.clue.image_url', $anime->image_url);
});

it('returns null media when no R2 base url is configured', function () {
    config(['filesystems.disks.r2.url' => null]);
    $anime = animeWithMedia();
    $attempt = DailyDropAttempt::factory()->create(['anime_id' => $anime->id, 'guesses_used' => 5]);

    $this->getJson('/api/v1/arcade/daily-drop', ['X-Guest-UUID' => $attempt->guest_uuid])
        ->assertOk()
        ->assertJsonPath('data.media', noMedia());
});
