<?php

use App\Models\MascotItem;
use App\Models\PlayerProgression;
use Database\Seeders\MascotItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(MascotItemSeeder::class));

const WARDROBE = '/api/v1/mascot/wardrobe';
const UNLOCK = '/api/v1/mascot/unlock';
const LOADOUT = '/api/v1/mascot/loadout';

function wardrobePlayer(array $headers, array $attributes): PlayerProgression
{
    return PlayerProgression::create(['guest_uuid' => $headers['X-Guest-UUID']] + $attributes);
}

test('seeding twice keeps one row per slug across every slot', function () {
    $this->seed(MascotItemSeeder::class);

    expect(MascotItem::count())->toBe(283)
        ->and(MascotItem::where('is_default', true)->count())->toBe(23)
        ->and(MascotItem::query()->get()->countBy('slot')->sortKeys()->all())
        ->toBe(['accessory' => 27, 'aura' => 13, 'background' => 11, 'base' => 8, 'dye' => 12, 'expression' => 16, 'eyes' => 13, 'face' => 22, 'footwear' => 11, 'frame' => 8, 'gesture' => 15, 'hair' => 29, 'headwear' => 27, 'hood' => 7, 'idle' => 6, 'move' => 10, 'outfit' => 39, 'skin' => 9]);
});

test('wardrobe returns the catalog with starter layers equipped', function () {
    $this->getJson(WARDROBE)->assertStatus(400);

    $response = $this->getJson(WARDROBE, guest())
        ->assertOk()
        ->assertJsonPath('data.coins', 0)
        ->assertJsonPath('data.level', 1)
        ->assertJsonPath('data.slots', ['background', 'base', 'skin', 'outfit', 'footwear', 'hood', 'gesture', 'expression', 'eyes', 'hair', 'dye', 'face', 'headwear', 'accessory', 'aura', 'idle', 'move', 'frame'])
        ->assertJsonPath('data.loadout.base.slug', 'base_classic')
        ->assertJsonPath('data.loadout.background.slug', 'bg_guild_slate')
        ->assertJsonPath('data.loadout.outfit.slug', 'outfit_recruit_tunic')
        ->assertJsonPath('data.loadout.frame.slug', 'frame_guild_basic')
        ->assertJsonPath('data.loadout.headwear', null)
        ->assertJsonPath('data.loadout.accessory', null)
        ->assertJsonPath('data.loadout.base.metadata.primary_hex', '#FDE7D3')
        ->assertJsonCount(283, 'data.catalog')
        ->assertJsonStructure(['data' => ['catalog' => [[
            'slug', 'name', 'slot', 'rarity', 'price_coins', 'unlock_level', 'is_default',
            'asset_key', 'metadata', 'is_owned', 'is_equipped', 'can_afford', 'meets_level',
        ]]]]);

    expect(collect($response->json('data.catalog'))->pluck('slot')->unique()->values()->all())
        ->toBe($response->json('data.slots'));
});

test('unlock spends coins once and can equip in the same call', function () {
    $headers = guest();
    $player = wardrobePlayer($headers, ['coins' => 320]);

    $this->postJson(UNLOCK, ['item_slug' => 'head_kitsune_mask', 'equip' => true], $headers)
        ->assertOk()
        ->assertJsonPath('data.coins', 170)
        ->assertJsonPath('data.unlocked_item.slug', 'head_kitsune_mask')
        ->assertJsonMissingPath('data.unlocked_item.is_owned')
        ->assertJsonPath('data.loadout.headwear.slug', 'head_kitsune_mask');

    $this->postJson(UNLOCK, ['item_slug' => 'head_kitsune_mask'], $headers)->assertStatus(409);
    $this->postJson(UNLOCK, ['item_slug' => 'base_classic'], $headers)->assertStatus(409);

    // Without `equip` the item is owned but not worn.
    $this->postJson(UNLOCK, ['item_slug' => 'acc_bento_box'], $headers)
        ->assertOk()
        ->assertJsonPath('data.loadout.accessory', null);

    $catalog = collect($this->getJson(WARDROBE, $headers)->json('data.catalog'))->keyBy('slug');

    expect($catalog['acc_bento_box'])->toMatchArray(['is_owned' => true, 'is_equipped' => false])
        ->and($catalog['head_kitsune_mask'])->toMatchArray(['is_owned' => true, 'is_equipped' => true])
        ->and($player->refresh()->coins)->toBe(100)
        ->and($player->mascotUnlocks()->count())->toBe(2);
});

test('unlock rejects missing items, short funds and low levels', function () {
    $headers = guest();
    $player = wardrobePlayer($headers, ['coins' => 100, 'level' => 9]);

    $this->postJson(UNLOCK, ['item_slug' => 'nope'], $headers)->assertStatus(404);
    MascotItem::where('slug', 'acc_bento_box')->update(['is_active' => false]);
    $this->postJson(UNLOCK, ['item_slug' => 'acc_bento_box'], $headers)->assertStatus(404);
    $this->postJson(UNLOCK, ['item_slug' => 'head_kitsune_mask'], $headers)
        ->assertStatus(422)->assertJsonValidationErrors('item_slug');
    $this->postJson(UNLOCK, ['item_slug' => 'outfit_vanguard_coat'], $headers)
        ->assertStatus(422)->assertJsonValidationErrors('item_slug');

    expect($player->refresh()->coins)->toBe(100)->and($player->mascotUnlocks()->count())->toBe(0);

    $player->update(['level' => 10]);
    $this->postJson(UNLOCK, ['item_slug' => 'outfit_vanguard_coat'], $headers)
        ->assertOk()->assertJsonPath('data.coins', 100);
});

test('loadout equips owned items and takes optional layers off', function () {
    $headers = guest();
    wardrobePlayer($headers, ['coins' => 500]);
    $this->postJson(UNLOCK, ['item_slug' => 'head_kitsune_mask'], $headers)->assertOk();
    $this->postJson(UNLOCK, ['item_slug' => 'acc_bento_box'], $headers)->assertOk();

    $this->putJson(LOADOUT, ['loadout' => ['headwear' => 'head_kitsune_mask', 'accessory' => 'acc_bento_box']], $headers)
        ->assertOk()
        ->assertJsonPath('data.loadout.headwear.slug', 'head_kitsune_mask')
        ->assertJsonPath('data.loadout.accessory.slug', 'acc_bento_box');

    $this->putJson(LOADOUT, ['loadout' => ['headwear' => null, 'accessory' => null, 'frame' => null]], $headers)
        ->assertOk()
        ->assertJsonPath('data.loadout.headwear', null)
        ->assertJsonPath('data.loadout.accessory', null)
        ->assertJsonPath('data.loadout.frame', null)
        ->assertJsonPath('data.loadout.base.slug', 'base_classic');

    // Removed layers stay off on the next read.
    $this->getJson(WARDROBE, $headers)->assertJsonPath('data.loadout.frame', null);
});

test('the basic expressions are free to change, and the rest have to be unlocked', function () {
    $headers = guest();
    $this->getJson(WARDROBE, $headers)->assertJsonPath('data.loadout.expression', null);

    foreach (['expr_joy', 'expr_wink', 'expr_determined', 'expr_tears', null] as $face) {
        $this->putJson(LOADOUT, ['loadout' => ['expression' => $face]], $headers)
            ->assertOk()->assertJsonPath('data.loadout.expression.slug', $face);
    }

    $this->putJson(LOADOUT, ['loadout' => ['expression' => 'expr_smug']], $headers)->assertStatus(422);
});

test('everyone can take the hood down and put it back up', function () {
    $headers = guest();
    $this->getJson(WARDROBE, $headers)->assertJsonPath('data.loadout.hood', null);

    foreach (['hood_off', 'hood_plain', null] as $hood) {
        $this->putJson(LOADOUT, ['loadout' => ['hood' => $hood]], $headers)
            ->assertOk()->assertJsonPath('data.loadout.hood.slug', $hood);
    }

    $this->putJson(LOADOUT, ['loadout' => ['hood' => 'hood_cat']], $headers)->assertStatus(422);
});

test('loadout rejects a bare base, unowned items and wrong slots without changing anything', function () {
    $headers = guest();

    foreach ([
        ['base' => null],
        ['base' => 'base_matcha'],
        ['headwear' => 'head_kitsune_mask'],
        ['headwear' => 'frame_guild_basic'],
        ['headwear' => 'nope'],
        ['tail' => null],
        ['outfit' => null, 'headwear' => 'head_mage_hat'],
    ] as $loadout) {
        $this->putJson(LOADOUT, ['loadout' => $loadout], $headers)->assertStatus(422);
    }

    $this->getJson(WARDROBE, $headers)
        ->assertJsonPath('data.loadout.base.slug', 'base_classic')
        ->assertJsonPath('data.loadout.outfit.slug', 'outfit_recruit_tunic');
});

test('progression and leagues expose the compact loadout without extra queries per player', function () {
    $headers = guest();
    $empty = array_fill_keys(['background', 'base', 'skin', 'outfit', 'footwear', 'hood', 'gesture', 'expression', 'eyes', 'hair', 'dye', 'face', 'headwear', 'accessory', 'aura', 'idle', 'move', 'frame'], null);

    $this->getJson('/api/v1/progression/me', $headers)->assertOk()->assertJsonPath('data.mascot_loadout', $empty);

    $this->getJson(WARDROBE, $headers)->assertOk();
    $this->getJson('/api/v1/progression/me', $headers)
        ->assertJsonPath('data.mascot_loadout.base', 'base_classic')
        ->assertJsonPath('data.mascot_loadout.headwear', null);

    $this->getJson('/api/v1/leagues/current', $headers)
        ->assertOk()
        ->assertJsonPath('data.leaderboard.0.mascot_loadout.base', 'base_classic');

    $mascotQueries = function () use ($headers): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/v1/leagues/current', $headers)->assertOk();
        DB::disableQueryLog();

        return collect(DB::getQueryLog())->filter(fn (array $q) => str_contains($q['query'], 'mascot_'))->count();
    };
    $alone = $mascotQueries();

    foreach (range(1, 3) as $i) {
        $other = guest();
        $this->getJson(WARDROBE, $other)->assertOk();
        $this->getJson('/api/v1/leagues/current', $other)->assertOk();
    }

    expect($mascotQueries())->toBe($alone)->toBe(2);
});
