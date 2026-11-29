<?php

/*
 * API contract for the Flutter client: one exact-structure test per /api/v1 endpoint.
 * `assertExactJsonStructure` fails on both missing and unexpected keys, so any change
 * to a response shape must update this file deliberately.
 */

use App\Models\Anime;
use App\Models\Character;
use App\Models\Comment;
use App\Models\DailyDropAttempt;
use App\Models\TierList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake();
    Http::preventStrayRequests();
});

afterEach(fn () => Http::assertNothingSent());

/* ---------------------------------------------------------------- shapes */

const ANIME_SUMMARY = ['id', 'title', 'image_url'];
const ANIME_FULL = ['id', 'title', 'title_english', 'image_url', 'type', 'episodes', 'score', 'year'];
const CLASH_ANIME = ['id', 'title', 'image_url', 'value'];
const PUBLIC_USER = ['id', 'name'];
const CHARACTER = ['id', 'name', 'image_url', 'anime'];
const VOTE = ['value', 'upvotes_count', 'downvotes_count'];

function authShape(): array
{
    return ['user' => ['id', 'name', 'email'], 'token'];
}

function dailyDropShape(bool $finished): array
{
    return ['data' => [
        'id', 'number',
        'clips' => ['*' => ['url', 'duration_ms']],
        'clues' => ['*' => ['type', 'label', 'value', 'image_url', 'zoom']],
        'max_guesses', 'guesses_used', 'solved', 'finished', 'correct',
        ...($finished ? ['answer' => ANIME_FULL] : ['answer']),
    ]];
}

function tierListShape(): array
{
    return [
        'id', 'title', 'description',
        'items' => ['*' => ['tier', 'anime_id', 'title', 'image_url']],
        'upvotes_count', 'downvotes_count', 'score', 'comments_count', 'my_vote',
        'user' => PUBLIC_USER,
        'created_at',
    ];
}

function commentShape(bool $withReplies = false): array
{
    return [
        'id', 'parent_id', 'body', 'upvotes_count', 'downvotes_count', 'score', 'my_vote',
        'user' => PUBLIC_USER,
        ...($withReplies ? ['replies' => ['*' => commentShape()]] : ['replies']),
        'created_at',
    ];
}

function paginated(array $item): array
{
    return [
        'data' => ['*' => $item],
        'links' => ['first', 'last', 'prev', 'next'],
        'meta' => [
            'current_page', 'from', 'last_page',
            'links' => ['*' => ['url', 'label', 'page', 'active']],
            'path', 'per_page', 'to', 'total',
        ],
    ];
}

/* ------------------------------------------------------------------ auth */

it('auth/register returns an unwrapped {user, token}', function () {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Rin', 'email' => 'rin@example.test',
        'password' => 'Password123!', 'password_confirmation' => 'Password123!',
    ])->assertCreated()->assertExactJsonStructure(authShape());
});

it('auth/login returns an unwrapped {user, token}', function () {
    User::factory()->create(['email' => 'rin@example.test', 'password' => 'Password123!']);

    $this->postJson('/api/v1/auth/login', ['email' => 'rin@example.test', 'password' => 'Password123!'])
        ->assertOk()
        ->assertExactJsonStructure(authShape());
});

it('auth/logout returns 204 with an empty body', function () {
    $token = User::factory()->create()->createToken('api')->plainTextToken;

    $response = $this->postJson('/api/v1/auth/logout', [], ['Authorization' => "Bearer {$token}"])
        ->assertNoContent();

    expect($response->getContent())->toBe('');
});

/* ------------------------------------------------------------ guest uuid */

it('rejects every arcade route without a valid X-Guest-UUID', function (string $method, string $uri) {
    $this->json($method, $uri)->assertStatus(400)->assertExactJsonStructure(['message']);
    $this->json($method, $uri, [], ['X-Guest-UUID' => 'not-a-uuid'])->assertStatus(400);
})->with([
    ['GET', '/api/v1/arcade/daily-drop'],
    ['POST', '/api/v1/arcade/daily-drop/guess'],
    ['GET', '/api/v1/arcade/mal-clash'],
    ['POST', '/api/v1/arcade/mal-clash/guess'],
    ['GET', '/api/v1/arcade/arena/bracket'],
    ['POST', '/api/v1/arcade/arena/vote'],
    ['POST', '/api/v1/arcade/arena/next-round'],
    ['GET', '/api/v1/arcade/red-flag/characters'],
    ['POST', '/api/v1/arcade/red-flag/scan'],
]);

/* ------------------------------------------------------------ daily drop */

it('arcade/daily-drop has a fixed shape with the answer hidden', function () {
    Anime::factory()->create(['is_top' => true, 'title' => 'Frieren', 'theme_audio_url' => 'https://a.animethemes.moe/x.ogg']);

    $this->getJson('/api/v1/arcade/daily-drop', guest())
        ->assertOk()
        ->assertExactJsonStructure(dailyDropShape(finished: false))
        ->assertJsonPath('data.answer', null)
        ->assertJsonPath('data.correct', null);
});

it('arcade/daily-drop/guess keeps the shape on a wrong guess', function () {
    Anime::factory()->create(['is_top' => true, 'title' => 'Frieren', 'type' => 'TV']);

    $this->postJson('/api/v1/arcade/daily-drop/guess', ['guess' => 'wrong'], guest())
        ->assertOk()
        ->assertExactJsonStructure(dailyDropShape(finished: false))
        ->assertJsonPath('data.correct', false)
        ->assertJsonPath('data.answer', null);
});

it('arcade/daily-drop/guess reveals the answer once finished', function () {
    Anime::factory()->create(['is_top' => true, 'title' => 'Frieren']);

    $this->postJson('/api/v1/arcade/daily-drop/guess', ['guess' => 'Frieren'], guest())
        ->assertOk()
        ->assertExactJsonStructure(dailyDropShape(finished: true))
        ->assertJsonPath('data.correct', true)
        ->assertJsonPath('data.answer.title', 'Frieren');
});

it('arcade/daily-drop/guess returns 422 when the drop is already finished', function () {
    $attempt = DailyDropAttempt::factory()->create([
        'anime_id' => Anime::factory()->create(['is_top' => true])->id,
        'guesses_used' => 6,
    ]);

    $this->postJson('/api/v1/arcade/daily-drop/guess', ['guess' => 'x'], ['X-Guest-UUID' => $attempt->guest_uuid])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This Daily Drop is already finished.');
});

/* ------------------------------------------------------------- mal clash */

it('arcade/mal-clash returns rounds with right.value as null', function () {
    Anime::factory()->count(4)->create();

    $response = $this->getJson('/api/v1/arcade/mal-clash?stat=members&rounds=2', guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['*' => ['stat', 'left' => CLASH_ANIME, 'right' => CLASH_ANIME]]]);

    expect($response->json('data.*.right.value'))->each->toBeNull();
});

it('arcade/mal-clash/guess returns the result', function () {
    [$left, $right] = Anime::factory()->count(2)->create();

    $this->postJson('/api/v1/arcade/mal-clash/guess', [
        'stat' => 'members', 'left_id' => $left->id, 'right_id' => $right->id, 'guess' => 'higher',
    ], guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['correct', 'stat', 'left_value', 'right_value']]);
});

/* ----------------------------------------------------------------- arena */

it('arcade/arena/bracket returns summary cards only, champion null', function () {
    Anime::factory()->count(4)->create();

    $this->getJson('/api/v1/arcade/arena/bracket?size=4', guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => [
            'champion',
            'pairs' => ['*' => ['left' => ANIME_SUMMARY, 'right' => ANIME_SUMMARY]],
        ]])
        ->assertJsonPath('data.champion', null);
});

it('arcade/arena/vote reveals both values', function () {
    [$left, $right] = Anime::factory()->count(2)->create();

    $this->postJson('/api/v1/arcade/arena/vote', [
        'left_id' => $left->id, 'right_id' => $right->id, 'picked_id' => $left->id,
    ], guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['correct', 'stat', 'winner_id', 'left' => CLASH_ANIME, 'right' => CLASH_ANIME]]);
});

it('arcade/arena/next-round returns summary pairs without stats, champion null', function () {
    $ids = Anime::factory()->count(4)->create(['score' => 9.1, 'members' => 1234])->pluck('id')->all();

    $response = $this->postJson('/api/v1/arcade/arena/next-round', ['winner_ids' => $ids], guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => [
            'champion',
            'pairs' => ['*' => ['left' => ANIME_SUMMARY, 'right' => ANIME_SUMMARY]],
        ]])
        ->assertJsonPath('data.champion', null);

    expect($response->getContent())->not->toContain('9.1')->not->toContain('1234');
});

it('arcade/arena/next-round crowns a champion, pairs null', function () {
    $id = Anime::factory()->create()->id;

    $this->postJson('/api/v1/arcade/arena/next-round', ['winner_ids' => [$id]], guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['champion' => ANIME_SUMMARY, 'pairs']])
        ->assertJsonPath('data.pairs', null);
});

it('arcade/arena/next-round rejects an odd number of winners above one', function (int $count) {
    $ids = Anime::factory()->count($count)->create()->pluck('id')->all();

    $this->postJson('/api/v1/arcade/arena/next-round', ['winner_ids' => $ids], guest())
        ->assertUnprocessable()
        ->assertJsonValidationErrors('winner_ids');
})->with([3, 5, 7]);

/* -------------------------------------------------------------- red flag */

it('arcade/red-flag/characters returns character cards', function () {
    Character::factory()->count(5)->create();

    $this->getJson('/api/v1/arcade/red-flag/characters', guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['*' => CHARACTER]]);
});

it('arcade/red-flag/scan keeps legacy fields and adds percentage + archetype', function () {
    $ids = collect([['yandere'], [], [], [], []])
        ->map(fn ($tags) => Character::factory()->create(['tags' => $tags])->id)
        ->all();

    $response = $this->postJson('/api/v1/arcade/red-flag/scan', ['character_ids' => $ids], guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => [
            'total', 'average', 'percentage',
            'archetype' => ['title', 'roast_copy', 'badge_color'],
            'results' => ['*' => ['character' => CHARACTER, 'score', 'verdict', 'flags']],
        ]]);

    // `flags` is always a JSON object, including for characters with no tags.
    foreach (json_decode($response->getContent())->data->results as $result) {
        expect($result->flags)->toBeObject();
    }
});

/* ------------------------------------------------------------ tier lists */

it('tier-lists index is paginated with the tier list shape', function (string $sort) {
    TierList::factory()->count(2)->create();

    $this->getJson("/api/v1/tier-lists?sort={$sort}")
        ->assertOk()
        ->assertExactJsonStructure(paginated(tierListShape()));
})->with(['new', 'top', 'hot']);

it('tier-lists pagination links keep the sort and the API path', function (string $sort) {
    config(['tier_lists.per_page' => 2]);
    TierList::factory()->count(3)->create();

    $response = $this->getJson("/api/v1/tier-lists?sort={$sort}")->assertOk();

    expect($response->json('links.next'))->toBe(url("/api/v1/tier-lists?sort={$sort}&page=2"))
        ->and($response->json('meta.path'))->toBe(url('/api/v1/tier-lists'));
})->with(['new', 'top', 'hot']);

it('tier-lists rejects an invalid sort with 422', function () {
    $this->getJson('/api/v1/tier-lists?sort=bogus')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sort');
});

it('tier-lists show returns one tier list', function () {
    $tierList = TierList::factory()->create();

    $this->getJson("/api/v1/tier-lists/{$tierList->id}")
        ->assertOk()
        ->assertExactJsonStructure(['data' => tierListShape()]);
});

it('tier-lists store returns the created tier list', function () {
    Sanctum::actingAs(User::factory()->create());
    $anime = Anime::factory()->create();

    $this->postJson('/api/v1/tier-lists', ['title' => 'Mine', 'items' => [['tier' => 'S', 'anime_id' => $anime->id]]])
        ->assertCreated()
        ->assertExactJsonStructure(['data' => tierListShape()]);
});

it('tier-lists update returns the updated tier list', function () {
    $tierList = TierList::factory()->create();
    Sanctum::actingAs($tierList->user);
    $anime = Anime::factory()->create();

    $this->putJson("/api/v1/tier-lists/{$tierList->id}", ['title' => 'Edited', 'items' => [['tier' => 'A', 'anime_id' => $anime->id]]])
        ->assertOk()
        ->assertExactJsonStructure(['data' => tierListShape()]);
});

it('tier-lists destroy returns 204', function () {
    $tierList = TierList::factory()->create();
    Sanctum::actingAs($tierList->user);

    $this->deleteJson("/api/v1/tier-lists/{$tierList->id}")->assertNoContent();
});

it('tier-lists votes returns the vote result', function () {
    $tierList = TierList::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/v1/tier-lists/{$tierList->id}/votes", ['value' => 1])
        ->assertOk()
        ->assertExactJsonStructure(['data' => VOTE]);
});

it('tier-lists anime-pool is paginated summary cards', function () {
    Anime::factory()->count(2)->create();

    $this->getJson('/api/v1/tier-lists/anime-pool')
        ->assertOk()
        ->assertExactJsonStructure(paginated(ANIME_SUMMARY));
});

/* -------------------------------------------------------------- comments */

it('comments index nests replies, and replies carry an empty replies list', function () {
    $tierList = TierList::factory()->create();
    $parent = Comment::factory()->create(['tier_list_id' => $tierList->id]);
    Comment::factory()->create(['tier_list_id' => $tierList->id, 'parent_id' => $parent->id]);

    $this->getJson("/api/v1/tier-lists/{$tierList->id}/comments")
        ->assertOk()
        ->assertExactJsonStructure(paginated(commentShape(withReplies: true)))
        ->assertJsonPath('data.0.replies.0.replies', []);
});

it('comments store returns the comment with an empty replies list', function () {
    $tierList = TierList::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/v1/tier-lists/{$tierList->id}/comments", ['body' => 'Hot take'])
        ->assertCreated()
        ->assertExactJsonStructure(['data' => commentShape()])
        ->assertJsonPath('data.replies', []);
});

it('comments update returns the comment with its replies', function () {
    $parent = Comment::factory()->create();
    Comment::factory()->create(['tier_list_id' => $parent->tier_list_id, 'parent_id' => $parent->id]);
    Sanctum::actingAs($parent->user);

    $this->putJson("/api/v1/comments/{$parent->id}", ['body' => 'Edited'])
        ->assertOk()
        ->assertExactJsonStructure(['data' => commentShape(withReplies: true)])
        ->assertJsonCount(1, 'data.replies');
});

it('comments destroy returns 204', function () {
    $comment = Comment::factory()->create();
    Sanctum::actingAs($comment->user);

    $this->deleteJson("/api/v1/comments/{$comment->id}")->assertNoContent();
});

it('comments votes returns the vote result', function () {
    $comment = Comment::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/v1/comments/{$comment->id}/votes", ['value' => -1])
        ->assertOk()
        ->assertExactJsonStructure(['data' => VOTE]);
});

/* ---------------------------------------------------------- rate limits */

it('throttles arcade requests per guest', function () {
    config(['rate_limits.arcade.per_guest' => 2]);
    Anime::factory()->count(2)->create();
    $headers = guest();

    $this->getJson('/api/v1/arcade/mal-clash?rounds=1', $headers)->assertOk();
    $this->getJson('/api/v1/arcade/mal-clash?rounds=1', $headers)->assertOk();
    $this->getJson('/api/v1/arcade/mal-clash?rounds=1', $headers)->assertTooManyRequests();

    // A different guest has its own budget.
    $this->getJson('/api/v1/arcade/mal-clash?rounds=1', guest())->assertOk();
});

it('throttles arcade requests per IP even when guests rotate UUIDs', function () {
    config(['rate_limits.arcade.per_ip' => 2]);
    Anime::factory()->count(2)->create();

    $this->getJson('/api/v1/arcade/mal-clash?rounds=1', guest())->assertOk();
    $this->getJson('/api/v1/arcade/mal-clash?rounds=1', guest())->assertOk();
    $this->getJson('/api/v1/arcade/mal-clash?rounds=1', guest())->assertTooManyRequests();
});

it('throttles tier list and comment routes', function () {
    config(['rate_limits.community.per_minute' => 2]);
    $tierList = TierList::factory()->create();

    $this->getJson('/api/v1/tier-lists')->assertOk();
    $this->getJson("/api/v1/tier-lists/{$tierList->id}/comments")->assertOk();
    $this->getJson('/api/v1/tier-lists')->assertTooManyRequests();
});
