<?php

use App\Models\Anime;
use App\Models\DailyDropAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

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
