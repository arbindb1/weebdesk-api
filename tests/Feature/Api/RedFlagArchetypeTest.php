<?php

use App\Models\Character;
use App\Services\RedFlagScorer;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('defines at least 25 archetypes with unique ids and only known tags', function () {
    $archetypes = config('redflags.archetypes');
    $tags = array_keys(config('redflags.weights'));

    expect(count($archetypes))->toBeGreaterThanOrEqual(25)
        ->and(collect($archetypes)->pluck('id')->duplicates())->toBeEmpty();

    foreach ($archetypes as $archetype) {
        expect($archetype)->toHaveKeys(['id', 'title', 'roast_copy', 'badge_color', 'traits'])
            ->and($archetype['badge_color'])->toMatch('/^#[0-9A-F]{6}$/i')
            ->and(array_diff(array_keys($archetype['traits']), $tags))->toBeEmpty();
    }
});

it('can reach every archetype', function () {
    $scorer = app(RedFlagScorer::class);

    foreach (config('redflags.archetypes') as $archetype) {
        expect($scorer->matchArchetype($archetype['traits'])['id'])->toBe($archetype['id'], $archetype['title']);
    }
});

it('returns the fallback archetype for a zero vector', function () {
    $scorer = app(RedFlagScorer::class);

    expect($scorer->matchArchetype([])['id'])->toBe(config('redflags.fallback_archetype.id'))
        ->and($scorer->matchArchetype(['yandere' => 0])['id'])->toBe(config('redflags.fallback_archetype.id'));
});

it('breaks ties by the lowest id', function () {
    config(['redflags.archetypes' => [
        ['id' => 9, 'title' => 'B', 'roast_copy' => '', 'badge_color' => '#000000', 'traits' => ['jealous' => 2.0]],
        ['id' => 3, 'title' => 'A', 'roast_copy' => '', 'badge_color' => '#000000', 'traits' => ['jealous' => 1.0]],
    ]]);

    expect(app(RedFlagScorer::class)->matchArchetype(['jealous' => 10])['id'])->toBe(3);
});

it('gives the same archetype and percentage regardless of pick order', function () {
    $ids = collect([['yandere', 'stalker'], ['violent'], ['jealous'], [], ['sadistic']])
        ->map(fn ($tags) => Character::factory()->create(['tags' => $tags])->id)
        ->all();

    $forward = $this->postJson('/api/v1/arcade/red-flag/scan', ['character_ids' => $ids], guest())->assertOk();
    $reverse = $this->postJson('/api/v1/arcade/red-flag/scan', ['character_ids' => array_reverse($ids)], guest())->assertOk();

    expect($reverse->json('data.archetype'))->toBe($forward->json('data.archetype'))
        ->and($reverse->json('data.percentage'))->toBe($forward->json('data.percentage'));
});

it('matches the archetype and percentage for a scan', function () {
    $ids = collect([['yandere'], ['yandere'], [], [], []])
        ->map(fn ($tags) => Character::factory()->create(['tags' => $tags])->id)
        ->all();

    // Two yandere picks: 40 + 40 + 0 + 0 + 0 = 80, average 16.
    $this->postJson('/api/v1/arcade/red-flag/scan', ['character_ids' => $ids], guest())
        ->assertOk()
        ->assertJsonPath('data.total', 80)
        ->assertJsonPath('data.percentage', 16)
        ->assertJsonPath('data.archetype.title', 'Knife Behind the Smile');
});

it('returns the green flag archetype when no picks have red flags', function () {
    $ids = Character::factory()->count(5)->create(['tags' => []])->pluck('id')->all();

    $this->postJson('/api/v1/arcade/red-flag/scan', ['character_ids' => $ids], guest())
        ->assertOk()
        ->assertJsonPath('data.percentage', 0)
        ->assertJsonPath('data.archetype.title', config('redflags.fallback_archetype.title'));
});
