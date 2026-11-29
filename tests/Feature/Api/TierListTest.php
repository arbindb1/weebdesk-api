<?php

use App\Models\Anime;
use App\Models\TierList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lets anyone read tier lists', function () {
    TierList::factory()->count(3)->create();

    $this->getJson('/api/v1/tier-lists')->assertOk()->assertJsonCount(3, 'data');
});

it('rejects creating a tier list without authentication', function () {
    $anime = Anime::factory()->create();

    $this->postJson('/api/v1/tier-lists', [
        'title' => 'Best Shonen',
        'items' => [['tier' => 'S', 'anime_id' => $anime->id]],
    ])->assertStatus(401);
});

it('lets an authenticated user create a tier list', function () {
    $user = User::factory()->create();
    $anime = Anime::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/tier-lists', [
        'title' => 'Best Shonen',
        'items' => [['tier' => 'S', 'anime_id' => $anime->id]],
    ])->assertCreated();

    expect($response->json('data.title'))->toBe('Best Shonen')
        ->and($response->json('data.user.id'))->toBe($user->id);
});

it('forbids a non-owner from updating or deleting a tier list', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $tierList = TierList::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($other)->putJson("/api/v1/tier-lists/{$tierList->id}", [
        'title' => 'Hijacked', 'items' => $tierList->items,
    ])->assertStatus(403);

    $this->actingAs($other)->deleteJson("/api/v1/tier-lists/{$tierList->id}")->assertStatus(403);
});

it('lets the owner update and delete their tier list', function () {
    $owner = User::factory()->create();
    $tierList = TierList::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($owner)->putJson("/api/v1/tier-lists/{$tierList->id}", [
        'title' => 'Updated title', 'items' => $tierList->items,
    ])->assertOk()->assertJson(['data' => ['title' => 'Updated title']]);

    $this->actingAs($owner)->deleteJson("/api/v1/tier-lists/{$tierList->id}")->assertStatus(204);
    expect(TierList::find($tierList->id))->toBeNull();
});

it('lets a user vote, change their vote, and retract it', function () {
    $user = User::factory()->create();
    $tierList = TierList::factory()->create();

    $up = $this->actingAs($user)->postJson("/api/v1/tier-lists/{$tierList->id}/votes", ['value' => 1])->assertOk();
    expect($up->json('data'))->toBe(['value' => 1, 'upvotes_count' => 1, 'downvotes_count' => 0]);

    $down = $this->actingAs($user)->postJson("/api/v1/tier-lists/{$tierList->id}/votes", ['value' => -1])->assertOk();
    expect($down->json('data'))->toBe(['value' => -1, 'upvotes_count' => 0, 'downvotes_count' => 1]);

    $retract = $this->actingAs($user)->postJson("/api/v1/tier-lists/{$tierList->id}/votes", ['value' => -1])->assertOk();
    expect($retract->json('data'))->toBe(['value' => null, 'upvotes_count' => 0, 'downvotes_count' => 0]);
});

it('sorts tier lists by top net score', function () {
    $low = TierList::factory()->create(['upvotes_count' => 1, 'downvotes_count' => 0]);
    $high = TierList::factory()->create(['upvotes_count' => 10, 'downvotes_count' => 1]);

    $response = $this->getJson('/api/v1/tier-lists?sort=top')->assertOk();

    expect($response->json('data.0.id'))->toBe($high->id)
        ->and($response->json('data.1.id'))->toBe($low->id);
});

it('sorts tier lists by hot score', function () {
    $old = TierList::factory()->create(['upvotes_count' => 5, 'created_at' => now()->subDays(10)]);
    $recent = TierList::factory()->create(['upvotes_count' => 5, 'created_at' => now()]);

    $response = $this->getJson('/api/v1/tier-lists?sort=hot')->assertOk();

    expect($response->json('data.0.id'))->toBe($recent->id)
        ->and($response->json('data.1.id'))->toBe($old->id);
});

it('does not expose author emails on public tier list responses', function (string $sort) {
    $tierList = TierList::factory()->create();

    $this->getJson("/api/v1/tier-lists?sort={$sort}")
        ->assertOk()
        ->assertJsonPath('data.0.user.id', $tierList->user_id)
        ->assertJsonMissingPath('data.0.user.email');

    $this->getJson("/api/v1/tier-lists/{$tierList->id}")
        ->assertOk()
        ->assertJsonPath('data.user.id', $tierList->user_id)
        ->assertJsonMissingPath('data.user.email');
})->with(['new', 'top', 'hot']);
