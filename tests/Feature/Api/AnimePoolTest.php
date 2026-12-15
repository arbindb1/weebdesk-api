<?php

use App\Models\Anime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(fn () => Http::preventStrayRequests());

it('returns lean anime objects to anyone, most popular first', function () {
    $niche = Anime::factory()->create(['members' => 10]);
    $popular = Anime::factory()->create(['members' => 1000]);

    $this->getJson('/api/v1/tier-lists/anime-pool')
        ->assertOk()
        ->assertExactJsonStructure([
            'data' => ['*' => ['id', 'title', 'title_english', 'title_japanese', 'title_romaji', 'image_url']],
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['current_page', 'from', 'last_page', 'links' => ['*' => ['url', 'label', 'page', 'active']], 'path', 'per_page', 'to', 'total'],
        ])
        ->assertJsonPath('data.0', ['id' => $popular->id, 'title' => $popular->title, 'title_english' => $popular->title_english ?: $popular->title, 'title_japanese' => $popular->title, 'title_romaji' => $popular->title, 'image_url' => $popular->image_url])
        ->assertJsonPath('data.1.id', $niche->id)
        ->assertJsonPath('meta.per_page', 50);
});

it('searches both titles case-insensitively', function () {
    $romaji = Anime::factory()->create(['title' => 'Shingeki no Kyojin', 'title_english' => 'Attack on Titan']);
    Anime::factory()->create(['title' => 'Monster', 'title_english' => null]);

    foreach (['KYOJIN', 'attack on'] as $term) {
        $this->getJson('/api/v1/tier-lists/anime-pool?q='.urlencode($term))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $romaji->id);
    }
});

it('treats wildcard characters in the search term literally', function (string $term) {
    $match = Anime::factory()->create(['title' => "Odd {$term} Title"]);
    Anime::factory()->create(['title' => 'Plain Title']);

    $this->getJson('/api/v1/tier-lists/anime-pool?q='.urlencode($term))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $match->id);
})->with(['%', '_', '!']);

it('uses limit as the page size and keeps the query in page links', function () {
    Anime::factory()->count(3)->sequence(fn ($s) => ['title' => "Saga {$s->index}"])->create();

    $response = $this->getJson('/api/v1/tier-lists/anime-pool?q=saga&limit=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 3);

    expect($response->json('links.next'))->toContain('q=saga', 'limit=2', 'page=2');
});

it('returns an empty list when nothing matches', function () {
    $this->getJson('/api/v1/tier-lists/anime-pool?q=nothing')->assertOk()->assertJsonPath('data', []);
});

it('rejects an out-of-range limit', function (int $limit) {
    $this->getJson("/api/v1/tier-lists/anime-pool?limit={$limit}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('limit');
})->with([0, 101]);
