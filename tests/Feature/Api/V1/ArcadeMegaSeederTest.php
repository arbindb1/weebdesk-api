<?php

/*
 * ArcadeMegaSeeder volume and idempotence, and exclude_ids on the endless solo modes.
 */

use App\Models\Anime;
use App\Models\AnimeQuote;
use App\Models\AuctionCharacter;
use App\Models\Character;
use App\Models\GuessWhoCharacter;
use App\Models\KbcTrio;
use App\Models\WyrPrompt;
use App\Support\ExcludeIds;
use Database\Seeders\ArcadeMegaSeeder;
use Database\Seeders\Data\AuctionData;
use Database\Seeders\Data\BlitzData;
use Database\Seeders\Data\GuessWhoData;
use Database\Seeders\Data\KbcData;
use Database\Seeders\Data\RedFlagData;
use Database\Seeders\Data\WyrData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake();
    Http::preventStrayRequests();
});

afterEach(fn () => Http::assertNothingSent());

/** Synced characters (with art) for every name the seeder links by name. */
function megaSyncCharacters(): void
{
    $anime = Anime::factory()->create(['mal_id' => 999_999, 'title' => 'Mega Fixture']);

    $names = collect(KbcData::all())->flatMap(fn (array $trio) => $trio[1])
        ->merge(array_column(AuctionData::all(), 0))
        ->merge(array_column(GuessWhoData::all(), 0))
        ->merge(array_column(RedFlagData::all(), 0))
        ->unique();

    foreach ($names as $name) {
        Character::factory()->create([
            'anime_id' => $anime->id,
            'name' => $name,
            'image_url' => 'https://img.test/'.Str::slug($name).'.jpg',
            'tags' => null,
        ]);
    }
}

/** @return array<string, int> */
function megaCounts(): array
{
    return [
        'wyr' => WyrPrompt::count(),
        'kbc' => KbcTrio::count(),
        'quotes' => AnimeQuote::count(),
        'auction' => AuctionCharacter::count(),
        'guess_who' => GuessWhoCharacter::count(),
        'anime' => Anime::count(),
        'characters' => Character::count(),
    ];
}

test('the seeder reaches every volume target and a second run adds no rows', function () {
    megaSyncCharacters();

    $this->seed(ArcadeMegaSeeder::class);
    $first = megaCounts();

    expect($first['wyr'])->toBeGreaterThanOrEqual(100)
        ->and($first['kbc'])->toBeGreaterThanOrEqual(60)
        ->and($first['quotes'])->toBeGreaterThanOrEqual(120)
        ->and($first['auction'])->toBeGreaterThanOrEqual(80)
        ->and($first['guess_who'])->toBeGreaterThanOrEqual(48);

    $this->seed(ArcadeMegaSeeder::class);

    expect(megaCounts())->toBe($first);
});

test('would you rather has 20 dilemmas in each category and keeps votes on a re-run', function () {
    $this->seed(ArcadeMegaSeeder::class);

    foreach (WyrData::CATEGORIES as $category) {
        expect(WyrPrompt::where('category', $category)->count())->toBe(20);
    }

    expect(WyrPrompt::query()->whereRaw('votes_a + votes_b < 300')->count())->toBe(0);

    $prompt = WyrPrompt::where('category', 'HOT TAKE')->firstOrFail();
    $prompt->increment('votes_a', 5);
    $votes = $prompt->fresh()->votes_a;

    $this->seed(ArcadeMegaSeeder::class);

    expect($prompt->fresh()->votes_a)->toBe($votes);
});

test('keep bench cut trios use three distinct characters that all have art', function () {
    megaSyncCharacters();
    $this->seed(ArcadeMegaSeeder::class);

    foreach (KbcTrio::all() as $trio) {
        expect(array_unique($trio->character_ids))->toHaveCount(3)
            ->and(Character::whereKey($trio->character_ids)->whereNotNull('image_url')->count())->toBe(3);
    }
});

test('trios are skipped, not faked, while their characters are not synced', function () {
    $this->seed(ArcadeMegaSeeder::class);

    expect(KbcTrio::count())->toBe(0)
        ->and(Character::count())->toBe(0);
});

test('squad auction clues never leak a name or an anime title and stats are valid', function () {
    $this->seed(ArcadeMegaSeeder::class);

    foreach (AuctionData::all() as [$name, $anime, $clue, $power, $attack, $speed, $iq, $hax, $durability]) {
        $lower = Str::lower($clue);

        foreach (explode(' ', Str::lower($name)) as $part) {
            if (strlen($part) > 3) {
                expect($lower)->not->toContain($part);
            }
        }

        expect($lower)->not->toContain(Str::lower($anime));

        foreach ([$power, $attack, $speed, $iq, $hax, $durability] as $value) {
            expect($value)->toBeBetween(1, 100);
        }
    }

    expect(AuctionCharacter::query()->pluck('power_level')->unique()->count())->toBeGreaterThan(20);
});

test('guess who traits are complete and no two cards share the same traits', function () {
    $this->seed(ArcadeMegaSeeder::class);

    $vectors = GuessWhoCharacter::all()->map(function (GuessWhoCharacter $card) {
        expect(array_keys($card->traits_json))->toBe(GuessWhoCharacter::TRAITS);

        return json_encode($card->traits_json);
    });

    expect($vectors)->toHaveCount(48)
        ->and($vectors->unique())->toHaveCount(48);
});

test('blitz trivia never contains its own answer', function () {
    foreach (BlitzData::all() as [, $title, $speaker, $prompt]) {
        if (in_array($speaker, [BlitzData::STUDIO, BlitzData::ABILITY, BlitzData::LORE], true)) {
            expect(Str::lower($prompt))->not->toContain(Str::lower($title));
        }
    }
});

test('synced images replace unlinked ones and a seeder re-run keeps them', function () {
    megaSyncCharacters();
    $this->seed(ArcadeMegaSeeder::class);

    $unlinked = AuctionCharacter::where('name', 'Lelouch vi Britannia')->first();

    // No synced character has this name, so the card stays unlinked instead of getting a guessed URL.
    expect($unlinked?->image_url)->toBeNull();

    $sasuke = AuctionCharacter::where('name', 'Sasuke Uchiha')->firstOrFail();
    expect($sasuke->image_url)->toBe('https://img.test/sasuke-uchiha.jpg');

    $this->seed(ArcadeMegaSeeder::class);
    expect($sasuke->fresh()->image_url)->toBe('https://img.test/sasuke-uchiha.jpg');
});

test('red flag tags are merged into synced characters without losing existing ones', function () {
    megaSyncCharacters();
    Character::where('name', 'Light Yagami')->update(['tags' => ['jealous']]);

    $this->seed(ArcadeMegaSeeder::class);

    $light = Character::where('name', 'Light Yagami')->firstOrFail();
    expect($light->tags)->toContain('jealous', 'manipulative', 'pathological_liar', 'violent');
});

test('exclude_ids parsing drops junk and keeps the newest 200', function () {
    expect(ExcludeIds::parse('1,2,x,-3,2, 4,0,'))->toBe([1, 2, 4])
        ->and(ExcludeIds::parse(null))->toBe([])
        ->and(ExcludeIds::parse(''))->toBe([]);

    $ids = ExcludeIds::parse(implode(',', range(1, 250)));

    expect($ids)->toHaveCount(200)
        ->and($ids[0])->toBe(51)
        ->and(end($ids))->toBe(250);
});

test('would you rather skips excluded prompts and falls back when all are excluded', function () {
    $this->seed(ArcadeMegaSeeder::class);
    $all = WyrPrompt::orderBy('id')->pluck('id');
    $exclude = $all->take(60)->implode(',');

    $ids = collect($this->getJson("/api/v1/arcade/would-you-rather?exclude_ids={$exclude}", guest())
        ->assertOk()->assertJsonCount(20, 'data')->json('data'))->pluck('id');

    expect($ids->intersect($all->take(60)))->toBeEmpty();

    $this->getJson('/api/v1/arcade/would-you-rather?exclude_ids='.$all->implode(','), guest())
        ->assertOk()->assertJsonCount(20, 'data');

    $this->getJson('/api/v1/arcade/would-you-rather?exclude_ids[]=1', guest())->assertJsonValidationErrors('exclude_ids');
});

test('keep bench cut skips excluded trios and falls back when all are excluded', function () {
    megaSyncCharacters();
    $this->seed(ArcadeMegaSeeder::class);
    $all = KbcTrio::orderBy('id')->pluck('id');

    $ids = collect($this->getJson('/api/v1/arcade/keep-bench-cut?exclude_ids='.$all->take(40)->implode(','), guest())
        ->assertOk()->assertJsonCount(10, 'data')->json('data'))->pluck('id');

    expect($ids->intersect($all->take(40)))->toBeEmpty();

    $this->getJson('/api/v1/arcade/keep-bench-cut?exclude_ids='.$all->implode(','), guest())
        ->assertOk()->assertJsonCount(10, 'data');
});

test('blitz skips excluded quote questions and falls back when all are excluded', function () {
    $this->seed(ArcadeMegaSeeder::class);
    $all = AnimeQuote::orderBy('id')->pluck('id');
    $exclude = $all->take(120);

    $ids = collect($this->getJson('/api/v1/arcade/blitz?mode=quotes&exclude_ids='.$exclude->implode(','), guest())
        ->assertOk()->assertJsonCount(15, 'data')->json('data'))->pluck('id');

    expect($ids->intersect($exclude))->toBeEmpty()
        ->and($ids->filter()->count())->toBe(15);

    // ExcludeIds::MAX is 200, so this excludes every quote.
    expect($all->count())->toBeLessThanOrEqual(200);
    $this->getJson('/api/v1/arcade/blitz?mode=quotes&exclude_ids='.$all->implode(','), guest())
        ->assertOk()->assertJsonCount(15, 'data');
});

test('blind rank skips excluded ids and falls back when the whole pool is excluded', function () {
    $anime = Anime::factory()->count(40)->create();
    $seen = $anime->take(35)->pluck('id');

    $ids = collect($this->getJson('/api/v1/arcade/blind-rank?exclude_ids='.$seen->implode(','), guest())
        ->assertOk()->assertJsonCount(5, 'data')->json('data'))->pluck('id');

    expect($ids->intersect($seen))->toBeEmpty();

    $this->getJson('/api/v1/arcade/blind-rank?exclude_ids='.$anime->pluck('id')->implode(','), guest())
        ->assertOk()->assertJsonCount(5, 'data');

    $characters = Character::factory()->count(12)->create();
    $this->getJson('/api/v1/arcade/blind-rank?type=characters&exclude_ids='.$characters->take(7)->pluck('id')->implode(','), guest())
        ->assertOk()->assertJsonCount(5, 'data');
});

test('blind rank draws from the 300 most popular anime with art', function () {
    Anime::factory()->count(310)->sequence(fn ($s) => ['popularity' => $s->index + 1])->create();
    $obscure = Anime::query()->where('popularity', '>', 300)->pluck('id');

    foreach (range(1, 6) as $_) {
        $ids = collect($this->getJson('/api/v1/arcade/blind-rank', guest())->assertOk()->json('data'))->pluck('id');

        expect($ids->intersect($obscure))->toBeEmpty();
    }
});

test('poster snipe practice rounds skip excluded anime and reopen when all are excluded', function () {
    $anime = Anime::factory()->count(6)->sequence(fn ($s) => [
        'popularity' => $s->index + 1,
        'image_url' => 'https://img.test/poster-'.$s->index.'.jpg',
    ])->create();

    $last = $anime->last();
    $seen = $anime->take(5)->pluck('id')->implode(',');

    $this->getJson("/api/v1/arcade/poster-snipe?round=1&exclude_ids={$seen}", guest())
        ->assertOk()
        ->assertJsonPath('data.image_url', $last->image_url);

    $this->getJson('/api/v1/arcade/poster-snipe?round=2&exclude_ids='.$anime->pluck('id')->implode(','), guest())
        ->assertOk()
        ->assertJsonPath('data.attempts_used', 0);
});

test('every blitz question lands as a quote row with at least 120 curated questions', function () {
    $this->seed(ArcadeMegaSeeder::class);

    expect(count(BlitzData::all()))->toBeGreaterThanOrEqual(120);

    foreach (BlitzData::all() as [, , , $prompt]) {
        expect(AnimeQuote::where('quote', $prompt)->exists())->toBeTrue();
    }
});

test('when curated characters are not synced, real main-cast trios fill the pool without duplicates', function () {
    Anime::factory()->count(70)->sequence(fn ($s) => ['popularity' => $s->index + 1])->create()
        ->each(fn (Anime $anime) => Character::factory()->count(3)->create(['anime_id' => $anime->id]));

    $this->seed(ArcadeMegaSeeder::class);
    $count = KbcTrio::count();

    expect($count)->toBe(60);

    foreach (KbcTrio::all() as $trio) {
        expect($trio->title)->toEndWith(': Main Cast')
            ->and(Character::whereKey($trio->character_ids)->whereNotNull('image_url')->count())->toBe(3);
    }

    $this->seed(ArcadeMegaSeeder::class);

    expect(KbcTrio::count())->toBe($count);
});
