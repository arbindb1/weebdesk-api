<?php

/*
 * Gatekeeper deck and Truck-kun pool: response contract, caching and seeder idempotency.
 */

use App\Models\Character;
use App\Models\GatekeeperId;
use App\Models\SurvivalBoss;
use App\Models\SurvivalCard;
use App\Services\ArcadePoolService;
use Database\Seeders\GatekeeperSeeder;
use Database\Seeders\SurvivalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const GATEKEEPER_DECK = '/api/v1/arcade/gatekeeper/deck';
const TRUCK_POOL = '/api/v1/arcade/truck-kun/pool';

beforeEach(function () {
    Http::fake();
    Http::preventStrayRequests();
    Cache::flush();
    $this->seed([GatekeeperSeeder::class, SurvivalSeeder::class]);
});

afterEach(fn () => Http::assertNothingSent());

test('both endpoints require a guest uuid', function () {
    $this->getJson(GATEKEEPER_DECK)->assertStatus(400);
    $this->getJson(TRUCK_POOL)->assertStatus(400);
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

test('the truck-kun pool follows its contract', function () {
    $response = $this->getJson(TRUCK_POOL, guest())->assertOk();

    $response->assertJsonCount(8, 'data.bosses')
        ->assertJsonCount(16, 'data.cards')
        ->assertJsonStructure(['data' => [
            'bosses' => [['id', 'name', 'anime_title', 'image_url', 'tier', 'hp', 'attack', 'weakness']],
            'cards' => [['id', 'name', 'type', 'cost', 'power', 'description', 'image_url']],
        ]]);

    $types = collect($response->json('data.cards'))->pluck('type')->unique()->sort()->values()->all();
    expect($types)->toBe(SurvivalCard::TYPES)
        ->and(collect($response->json('data.bosses'))->pluck('weakness')->diff(SurvivalCard::TYPES))->toBeEmpty();
});

test('the pools are served from cache until a seeder flushes them', function () {
    $this->getJson(TRUCK_POOL, guest())->assertOk();

    SurvivalBoss::query()->delete();
    $this->getJson(TRUCK_POOL, guest())->assertJsonCount(8, 'data.bosses');

    ArcadePoolService::flush();
    $this->getJson(TRUCK_POOL, guest())->assertJsonCount(0, 'data.bosses');
});

test('the seeders are idempotent', function () {
    $this->seed([GatekeeperSeeder::class, SurvivalSeeder::class]);

    expect(GatekeeperId::count())->toBe(16)
        ->and(SurvivalBoss::count())->toBe(8)
        ->and(SurvivalCard::count())->toBe(16);
});

test('images come from synced characters and fall back to null', function () {
    expect(GatekeeperId::query()->where('slug', 'saitama')->value('image_url'))->toBeNull()
        ->and(SurvivalBoss::query()->where('slug', 'frieza')->value('character_id'))->toBeNull();

    Character::factory()->create(['name' => 'Frieza', 'image_url' => 'https://cdn.test/frieza.jpg']);
    Character::factory()->create(['name' => 'Uchiha, Madara', 'image_url' => 'https://cdn.test/madara.jpg']);

    $this->seed(SurvivalSeeder::class);

    expect(SurvivalBoss::query()->where('slug', 'frieza')->value('image_url'))->toBe('https://cdn.test/frieza.jpg')
        ->and(SurvivalBoss::query()->where('slug', 'madara-uchiha')->value('image_url'))->toBe('https://cdn.test/madara.jpg')
        ->and(SurvivalBoss::query()->where('slug', 'frieza')->value('character_id'))->not->toBeNull();
});
