<?php

use App\Models\Anime;
use App\Models\Comment;
use App\Models\TierList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(fn () => Http::preventStrayRequests());

const TIER_LIST_KEYS = [
    'id', 'title', 'description', 'post_type', 'metadata',
    'items' => ['*' => ['tier', 'anime_id', 'title', 'title_english', 'title_japanese', 'title_romaji', 'image_url']],
    'upvotes_count', 'downvotes_count', 'score', 'comments_count', 'my_vote',
    'user' => ['id', 'name'],
    'created_at',
];

function tierListWith(Anime $anime, array $attributes = []): TierList
{
    return TierList::factory()->create([...$attributes, 'items' => [['tier' => 'S', 'anime_id' => $anime->id]]]);
}

function hydratedItem(Anime $anime): array
{
    return ['tier' => 'S', 'anime_id' => $anime->id, 'title' => $anime->title, 'title_english' => $anime->title_english ?: $anime->title, 'title_japanese' => $anime->title, 'title_romaji' => $anime->title, 'image_url' => $anime->image_url];
}

it('hydrates items on the index for every sort', function (string $sort) {
    $anime = Anime::factory()->create();
    tierListWith($anime);

    $this->getJson("/api/v1/tier-lists?sort={$sort}")
        ->assertOk()
        ->assertJsonStructure(['data' => ['*' => TIER_LIST_KEYS]])
        ->assertJsonPath('data.0.items.0', hydratedItem($anime))
        ->assertJsonPath('data.0.my_vote', null);
})->with(['new', 'top', 'hot']);

it('hydrates items on show, create and update', function () {
    $user = User::factory()->create();
    $anime = Anime::factory()->create();
    $other = Anime::factory()->create();
    $payload = fn (Anime $a) => ['title' => 'Mine', 'items' => [['tier' => 'S', 'anime_id' => $a->id]]];

    $created = $this->actingAs($user)->postJson('/api/v1/tier-lists', $payload($anime))
        ->assertCreated()
        ->assertExactJsonStructure(['data' => TIER_LIST_KEYS])
        ->assertJsonPath('data.items.0', hydratedItem($anime))
        ->assertJsonPath('data.upvotes_count', 0)
        ->assertJsonPath('data.comments_count', 0);

    $url = '/api/v1/tier-lists/'.$created->json('data.id');

    $this->getJson($url)->assertOk()->assertJsonPath('data.items.0', hydratedItem($anime));

    $this->actingAs($user)->putJson($url, $payload($other))
        ->assertOk()
        ->assertJsonPath('data.items.0', hydratedItem($other));
});

it('returns null title and image for an anime that no longer exists', function () {
    $anime = Anime::factory()->create();
    $tierList = tierListWith($anime);
    $anime->delete();

    $this->getJson("/api/v1/tier-lists/{$tierList->id}")
        ->assertOk()
        ->assertJsonPath('data.items.0', ['tier' => 'S', 'anime_id' => $anime->id, 'title' => null, 'title_english' => null, 'title_japanese' => null, 'title_romaji' => null, 'image_url' => null]);
});

it('loads item anime and my votes in one query each, however many lists there are', function () {
    TierList::factory()->count(5)->create();
    $token = User::factory()->create()->createToken('api')->plainTextToken;

    DB::enableQueryLog();
    $this->withToken($token)->getJson('/api/v1/tier-lists')->assertOk();
    $queries = collect(DB::getQueryLog())->pluck('query');

    expect($queries->filter(fn (string $q) => str_contains($q, 'from "anime"')))->toHaveCount(1)
        ->and($queries->filter(fn (string $q) => str_contains($q, 'from "votes"')))->toHaveCount(1);
});

it('returns the token owner\'s vote on tier lists', function (int $value) {
    $viewer = User::factory()->create();
    $tierList = TierList::factory()->create();
    $tierList->votes()->create(['user_id' => User::factory()->create()->id, 'value' => -$value]);
    $tierList->votes()->create(['user_id' => $viewer->id, 'value' => $value]);
    $this->withToken($viewer->createToken('api')->plainTextToken);

    $this->getJson('/api/v1/tier-lists')->assertOk()->assertJsonPath('data.0.my_vote', $value);
    $this->getJson("/api/v1/tier-lists/{$tierList->id}")->assertOk()->assertJsonPath('data.my_vote', $value);
})->with([1, -1]);

it('returns a null my_vote without a valid token or without a vote', function (?string $token) {
    $tierList = TierList::factory()->create();
    $tierList->votes()->create(['user_id' => User::factory()->create()->id, 'value' => 1]);
    $token = $token === 'non-voter' ? User::factory()->create()->createToken('api')->plainTextToken : $token;

    if ($token) {
        $this->withToken($token);
    }

    $this->getJson("/api/v1/tier-lists/{$tierList->id}")->assertOk()->assertJsonPath('data.my_vote', null);
})->with([null, 'not-a-real-token', 'non-voter']);

it('returns my_vote on comments and their replies', function () {
    $viewer = User::factory()->create();
    $tierList = TierList::factory()->create();
    $comment = Comment::factory()->create(['tier_list_id' => $tierList->id]);
    $reply = Comment::factory()->create(['tier_list_id' => $tierList->id, 'parent_id' => $comment->id]);
    $comment->votes()->create(['user_id' => $viewer->id, 'value' => 1]);
    $reply->votes()->create(['user_id' => $viewer->id, 'value' => -1]);
    $url = "/api/v1/tier-lists/{$tierList->id}/comments";

    $this->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.0.my_vote', null)
        ->assertJsonPath('data.0.replies.0.my_vote', null);

    $this->withToken($viewer->createToken('api')->plainTextToken)->getJson($url)
        ->assertOk()
        ->assertJsonStructure(['data' => ['*' => ['id', 'my_vote', 'replies' => ['*' => ['id', 'my_vote']]]]])
        ->assertJsonPath('data.0.my_vote', 1)
        ->assertJsonPath('data.0.replies.0.my_vote', -1);
});

it('keeps my_vote when the owner edits a comment', function () {
    $user = User::factory()->create();
    $comment = Comment::factory()->create(['user_id' => $user->id]);
    $comment->votes()->create(['user_id' => $user->id, 'value' => 1]);

    $this->actingAs($user)->putJson("/api/v1/comments/{$comment->id}", ['body' => 'Edited'])
        ->assertOk()
        ->assertJsonPath('data.my_vote', 1);
});
