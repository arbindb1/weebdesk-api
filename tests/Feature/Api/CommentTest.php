<?php

use App\Models\Comment;
use App\Models\TierList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lets anyone read comments on a tier list', function () {
    $tierList = TierList::factory()->create();
    Comment::factory()->create(['tier_list_id' => $tierList->id]);

    $this->getJson("/api/v1/tier-lists/{$tierList->id}/comments")->assertOk()->assertJsonCount(1, 'data');
});

it('rejects commenting without authentication', function () {
    $tierList = TierList::factory()->create();

    $this->postJson("/api/v1/tier-lists/{$tierList->id}/comments", ['body' => 'Great list!'])
        ->assertStatus(401);
});

it('lets an authenticated user post a top-level comment', function () {
    $user = User::factory()->create();
    $tierList = TierList::factory()->create(['comments_count' => 0]);

    $this->actingAs($user)->postJson("/api/v1/tier-lists/{$tierList->id}/comments", ['body' => 'Great list!'])
        ->assertCreated()
        ->assertJson(['data' => ['body' => 'Great list!', 'parent_id' => null]]);

    expect($tierList->refresh()->comments_count)->toBe(1);
});

it('lets a user reply one level deep but rejects a second level', function () {
    $user = User::factory()->create();
    $tierList = TierList::factory()->create();
    $topLevel = Comment::factory()->create(['tier_list_id' => $tierList->id]);

    $reply = $this->actingAs($user)->postJson("/api/v1/tier-lists/{$tierList->id}/comments", [
        'body' => 'Agreed!', 'parent_id' => $topLevel->id,
    ])->assertCreated();

    $this->actingAs($user)->postJson("/api/v1/tier-lists/{$tierList->id}/comments", [
        'body' => 'Nested too deep', 'parent_id' => $reply->json('data.id'),
    ])->assertUnprocessable()->assertJsonValidationErrors('parent_id');
});

it('forbids a non-owner from editing or deleting a comment', function () {
    $author = User::factory()->create();
    $other = User::factory()->create();
    $comment = Comment::factory()->create(['user_id' => $author->id]);

    $this->actingAs($other)->putJson("/api/v1/comments/{$comment->id}", ['body' => 'Hijacked'])->assertStatus(403);
    $this->actingAs($other)->deleteJson("/api/v1/comments/{$comment->id}")->assertStatus(403);
});

it('lets a user vote on a comment', function () {
    $user = User::factory()->create();
    $comment = Comment::factory()->create();

    $response = $this->actingAs($user)->postJson("/api/v1/comments/{$comment->id}/votes", ['value' => 1])->assertOk();

    expect($response->json('data'))->toBe(['value' => 1, 'upvotes_count' => 1, 'downvotes_count' => 0]);
});

it('does not expose author emails on comments or replies', function () {
    $tierList = TierList::factory()->create();
    $topLevel = Comment::factory()->create(['tier_list_id' => $tierList->id]);
    $reply = Comment::factory()->create(['tier_list_id' => $tierList->id, 'parent_id' => $topLevel->id]);

    $this->getJson("/api/v1/tier-lists/{$tierList->id}/comments")
        ->assertOk()
        ->assertJsonPath('data.0.user.id', $topLevel->user_id)
        ->assertJsonPath('data.0.replies.0.user.id', $reply->user_id)
        ->assertJsonMissingPath('data.0.user.email')
        ->assertJsonMissingPath('data.0.replies.0.user.email');
});

it('paginates top-level comments, newest first, with their replies', function () {
    $tierList = TierList::factory()->create();
    $comments = Comment::factory()
        ->count(21)
        ->sequence(fn ($sequence) => ['created_at' => now()->subMinutes(30 - $sequence->index)])
        ->create(['tier_list_id' => $tierList->id]);
    $oldest = $comments->first();

    // Replies must not count towards the page size or total.
    Comment::factory()->count(2)->create(['tier_list_id' => $tierList->id, 'parent_id' => $oldest->id]);

    $url = "/api/v1/tier-lists/{$tierList->id}/comments";

    $this->getJson($url)
        ->assertOk()
        ->assertJsonCount(20, 'data')
        ->assertJsonPath('data.0.id', $comments->last()->id)
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.per_page', 20)
        ->assertJsonPath('meta.total', 21)
        ->assertJsonStructure(['links' => ['first', 'last', 'prev', 'next']]);

    $this->getJson("{$url}?page=2")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $oldest->id)
        ->assertJsonCount(2, 'data.0.replies')
        ->assertJsonPath('links.next', null);
});
