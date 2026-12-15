<?php

use App\Models\Anime;
use App\Models\Character;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('rejects arcade requests without a valid guest uuid', function () {
    $this->getJson('/api/v1/arcade/mal-clash')->assertStatus(400);
    $this->getJson('/api/v1/arcade/mal-clash', ['X-Guest-UUID' => 'nope'])->assertStatus(400);
});

it('serves a mal clash batch hiding the right-hand value', function () {
    Anime::factory()->count(6)->create();

    $response = $this->getJson('/api/v1/arcade/mal-clash?stat=members&rounds=3', guest())
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonStructure(['data' => [['stat', 'left' => ['id', 'title', 'image_url', 'value'], 'right' => ['id', 'title', 'image_url', 'value']]]]);

    expect($response->json('data.0.right'))->toHaveKey('value')
        ->and($response->json('data.*.right.value'))->each->toBeNull()
        ->and($response->json('data.*.left.value'))->each->not->toBeNull();
});

it('validates mal clash params', function () {
    $this->getJson('/api/v1/arcade/mal-clash?stat=bogus', guest())
        ->assertUnprocessable()->assertJsonValidationErrors('stat');
});

it('judges higher/lower guesses', function (string $guess, bool $expected) {
    $left = Anime::factory()->create(['score' => 7.0]);
    $right = Anime::factory()->create(['score' => 8.0]);

    $this->postJson('/api/v1/arcade/mal-clash/guess', [
        'stat' => 'score', 'left_id' => $left->id, 'right_id' => $right->id, 'guess' => $guess,
    ], guest())
        ->assertOk()
        ->assertJson(['data' => ['correct' => $expected, 'left_value' => 7, 'right_value' => 8]]);
})->with([['higher', true], ['lower', false]]);

it('counts ties as correct', function () {
    $left = Anime::factory()->create(['score' => 8.0]);
    $right = Anime::factory()->create(['score' => 8.0]);

    $this->postJson('/api/v1/arcade/mal-clash/guess', [
        'stat' => 'score', 'left_id' => $left->id, 'right_id' => $right->id, 'guess' => 'lower',
    ], guest())->assertJson(['data' => ['correct' => true]]);
});

