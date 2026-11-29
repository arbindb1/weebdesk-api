<?php

use App\Models\Anime;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('rejects arena requests without a valid guest uuid', function () {
    $this->getJson('/api/v1/arcade/arena/bracket')->assertStatus(400);
});

it('serves a hidden bracket of matchups', function () {
    Anime::factory()->count(8)->create();

    $this->getJson('/api/v1/arcade/arena/bracket', guest())
        ->assertOk()
        ->assertJsonCount(4, 'data.pairs')
        ->assertJsonStructure(['data' => ['pairs' => [['left' => ['id', 'title'], 'right' => ['id', 'title']]]]]);
});

it('judges a vote by the chosen stat and reveals both sides', function () {
    $left = Anime::factory()->create(['favorites' => 100]);
    $right = Anime::factory()->create(['favorites' => 200]);

    $response = $this->postJson('/api/v1/arcade/arena/vote', [
        'stat' => 'favorites', 'left_id' => $left->id, 'right_id' => $right->id, 'picked_id' => $right->id,
    ], guest())->assertOk();

    expect($response->json('data.correct'))->toBeTrue()
        ->and($response->json('data.winner_id'))->toBe($right->id)
        ->and($response->json('data.left.value'))->toBe(100)
        ->and($response->json('data.right.value'))->toBe(200);
});

it('pairs winners into the next round', function () {
    $winners = Anime::factory()->count(4)->create();

    $this->postJson('/api/v1/arcade/arena/next-round', ['winner_ids' => $winners->pluck('id')->all()], guest())
        ->assertOk()
        ->assertJsonCount(2, 'data.pairs');
});

it('crowns a champion when one winner remains', function () {
    $champion = Anime::factory()->create();

    $response = $this->postJson('/api/v1/arcade/arena/next-round', ['winner_ids' => [$champion->id]], guest())
        ->assertOk();

    expect($response->json('data.champion.id'))->toBe($champion->id);
});
