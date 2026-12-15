<?php

/*
 * Gatekeeper deck: response contract, caching and seeder idempotency.
 */

use App\Models\Character;
use App\Models\GatekeeperId;
use App\Services\ArcadePoolService;
use Database\Seeders\GatekeeperSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const GATEKEEPER_DECK = '/api/v1/arcade/gatekeeper/deck';

beforeEach(function () {
    Http::fake();
    Http::preventStrayRequests();
    Cache::flush();
    $this->seed(GatekeeperSeeder::class);
});

afterEach(fn () => Http::assertNothingSent());

test('the endpoint requires a guest uuid', function () {
    $this->getJson(GATEKEEPER_DECK)->assertStatus(400);
});

test('the gatekeeper deck follows its contract', function () {
    $response = $this->getJson(GATEKEEPER_DECK, guest())->assertOk();

    $response->assertJsonCount(16, 'data')
        ->assertJsonStructure(['data' => [['id', 'name', 'anime_title', 'image_url', 'fields' => ['affiliation', 'role'], 'verdict', 'reason']]]);

    $verdicts = collect($response->json('data'))->pluck('verdict')->unique()->sort()->values()->all();
    expect($verdicts)->toBe(['admit', 'deny']);
});

test('the gatekeeper deck honours limit and exclude_ids', function () {
    $this->getJson(GATEKEEPER_DECK.'?limit=5', guest())->assertOk()->assertJsonCount(5, 'data');

    $excluded = GatekeeperId::query()->orderBy('id')->limit(10)->pluck('id')->implode(',');
    $ids = collect($this->getJson(GATEKEEPER_DECK."?exclude_ids={$excluded}", guest())->json('data'))->pluck('id');

    expect($ids)->toHaveCount(6)->and($ids->intersect(explode(',', $excluded)))->toBeEmpty();
});

test('the gatekeeper deck rejects a bad limit', function () {
    $this->getJson(GATEKEEPER_DECK.'?limit=0', guest())->assertJsonValidationErrorFor('limit');
    $this->getJson(GATEKEEPER_DECK.'?limit=51', guest())->assertJsonValidationErrorFor('limit');
});

test('the deck is served from cache until a seeder flushes it', function () {
    $this->getJson(GATEKEEPER_DECK, guest())->assertOk()->assertJsonCount(16, 'data');

    GatekeeperId::query()->delete();
    $this->getJson(GATEKEEPER_DECK, guest())->assertJsonCount(16, 'data');

    ArcadePoolService::flush();
    $this->getJson(GATEKEEPER_DECK, guest())->assertJsonCount(0, 'data');
});

test('the seeder is idempotent', function () {
    $this->seed(GatekeeperSeeder::class);

    expect(GatekeeperId::count())->toBe(16);
});

test('images fall back to null until a character is synced, then fill in', function () {
    expect(GatekeeperId::query()->where('slug', 'saitama')->value('image_url'))->toBeNull();

    Character::factory()->create(['name' => 'Saitama', 'image_url' => 'https://cdn.test/saitama.jpg']);
    $this->seed(GatekeeperSeeder::class);

    expect(GatekeeperId::query()->where('slug', 'saitama')->value('image_url'))->toBe('https://cdn.test/saitama.jpg');
});
