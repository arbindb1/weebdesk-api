<?php

/*
 * Poster Snipe franchise grouping, shared title keys, exclude_ids on party modes,
 * Would You Rather art and community result cards.
 */

use App\Models\Anime;
use App\Models\Character;
use App\Models\PassTheBombPrompt;
use App\Models\TierList;
use App\Models\User;
use App\Models\WeebFeudQuestion;
use App\Models\WyrPrompt;
use App\Services\WyrArtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function show(string $title, array $attributes = []): Anime
{
    return Anime::factory()->create(array_merge(['title' => $title, 'title_english' => null, 'image_url' => 'https://cdn.example.test/'.md5($title).'.jpg'], $attributes));
}

function spyFamily(): array
{
    return [
        'base' => show('SPY×FAMILY', ['title_english' => 'SPY x FAMILY', 'members' => 900]),
        'season' => show('SPY×FAMILY Season 2', ['title_english' => 'SPY x FAMILY Season 2', 'members' => 5000]),
        'part' => show('SPY×FAMILY Part 2', ['members' => 800]),
        'movie' => show('SPY×FAMILY CODE: White', ['type' => 'Movie', 'members' => 700]),
    ];
}

it('lists one poster snipe entry per series', function () {
    $spy = spyFamily();
    show('Mob Psycho 100');
    show('Mob Psycho 100 II');
    show('Dragon Ball');
    show('Dragon Ball Z');
    show('Shingeki no Kyojin', ['members' => 100]);
    show('Shingeki no Kyojin: The Final Season Part 2', ['members' => 500]);
    show('Jujutsu Kaisen');
    show('Jujutsu Kaisen 0', ['type' => 'Movie']);

    $entries = collect($this->getJson('/api/v1/arcade/poster-snipe/catalog', guest())->assertOk()->json('data'));

    expect($entries->pluck('title')->all())
        ->toBe(['Dragon Ball', 'Dragon Ball Z', 'Jujutsu Kaisen', 'Mob Psycho 100', 'SPY×FAMILY', 'Shingeki no Kyojin'])
        ->and($entries->firstWhere('title', 'SPY×FAMILY'))
        ->toMatchArray(['id' => $spy['base']->id, 'title_english' => 'SPY x FAMILY', 'title_japanese' => 'SPY×FAMILY'])
        ->and($entries->firstWhere('title', 'SPY×FAMILY')['aliases'])->toContain('SPY x FAMILY', 'SPY×FAMILY CODE: White');
});

it('searches the anime pool by series only when asked', function () {
    $spy = spyFamily();

    $this->getJson('/api/v1/tier-lists/anime-pool?group=franchise&q=spy+x+family')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $spy['base']->id)
        ->assertJsonPath('data.0.title', 'SPY×FAMILY')
        ->assertJsonPath('data.0.title_japanese', 'SPY×FAMILY')
        ->assertJsonPath('data.0.image_url', $spy['base']->image_url)
        ->assertJsonPath('meta.total', 1);

    $this->getJson('/api/v1/tier-lists/anime-pool')->assertJsonCount(4, 'data')
        ->assertJsonMissingPath('data.0.aliases');
});

it('accepts the series name for a sequel or movie poster', function (string $key, string $guess) {
    $spy = spyFamily();
    // Only the chosen entry can be picked for the daily puzzle.
    $spy[$key]->update(['is_top' => true]);

    $this->postJson('/api/v1/arcade/poster-snipe/guess', ['guess' => $guess], guest())
        ->assertOk()
        ->assertJsonPath('data.correct', true)
        ->assertJsonPath('data.answer.id', $spy[$key]->id);
})->with([
    ['season', 'spy x family'],
    ['part', 'SPY×FAMILY'],
    ['movie', 'Spy x Family'],
]);

it('still rejects another series', function () {
    spyFamily()['movie']->update(['is_top' => true]);
    show('Family Guy');

    $this->postJson('/api/v1/arcade/poster-snipe/guess', ['guess' => 'Family Guy'], guest())
        ->assertJsonPath('data.correct', false);
});

it('skips excluded prompts and tops up with the oldest seen', function (string $uri, Closure $make) {
    $ids = $make();
    $seen = implode(',', array_slice($ids, 0, -2));

    $fresh = $this->getJson("{$uri}&exclude_ids={$seen}", guest())->assertOk()->json('data');
    expect(array_column($fresh, 'id'))->toContain($ids[count($ids) - 2], $ids[count($ids) - 1])
        ->toHaveCount(5)
        // Three top-ups, taken from the start of the list.
        ->toContain($ids[0], $ids[1], $ids[2]);

    $asArray = http_build_query(['exclude_ids' => $ids]);
    $this->getJson("{$uri}&{$asArray}", guest())->assertOk()->assertJsonCount(5, 'data');
})->with([
    'bomb' => ['/api/v1/pass-and-play/bomb/prompts?count=5', fn () => collect(range(1, 8))
        ->map(fn (int $n) => PassTheBombPrompt::query()->create(['prompt' => "P{$n}", 'category' => PassTheBombPrompt::CATEGORIES[0], 'difficulty' => PassTheBombPrompt::DIFFICULTIES[0]])->id)->all()],
    'weeb feud' => ['/api/v1/pass-and-play/weeb-feud/questions?count=5', fn () => collect(range(1, 8))
        ->map(fn (int $n) => WeebFeudQuestion::query()->create(['prompt' => "Q{$n}", 'category' => WeebFeudQuestion::CATEGORIES[0], 'difficulty' => WeebFeudQuestion::DIFFICULTIES[0], 'answers' => []])->id)->all()],
]);

it('excludes charades cards by card id and returns both titles', function () {
    $anime = Anime::factory()->count(12)->create(['title_english' => null]);
    $seen = $anime->take(2)->map(fn (Anime $a) => "anime_{$a->id}")->implode(',');

    $cards = $this->getJson("/api/v1/pass-and-play/charades/cards?deck=popular_anime&count=10&exclude_ids={$seen}", guest())
        ->assertOk()->json('data');

    expect(array_column($cards, 'id'))->toHaveCount(10)
        ->not->toContain("anime_{$anime[0]->id}", "anime_{$anime[1]->id}")
        ->and($cards[0]['title_english'])->toBe($cards[0]['title_japanese'])
        ->and($cards[0]['title_romaji'])->not->toBeEmpty();
});

it('rejects an exclude_ids value that is not a list', function () {
    $this->getJson('/api/v1/arcade/chrono-drop?exclude_ids='.str_repeat('1', 5001), guest())
        ->assertJsonValidationErrors('exclude_ids');
});

it('fills would you rather art from synced characters and posters', function () {
    $show = show('Death Note');
    Character::factory()->for($show)->create(['name' => 'Light Yagami', 'image_url' => 'https://cdn.example.test/light.jpg']);
    $prompt = WyrPrompt::query()->create(['option_a' => "Get Light's Death Note", 'option_b' => 'Death Note is perfect to the end']);
    $plain = WyrPrompt::query()->create(['option_a' => 'Sub forever', 'option_b' => 'Dub forever']);

    expect(app(WyrArtService::class)->fill())->toBe(2)
        ->and($prompt->refresh()->image_a_url)->toBe('https://cdn.example.test/light.jpg')
        ->and($prompt->image_b_url)->toBe($show->image_url)
        ->and($plain->refresh()->image_a_url)->toBeNull();
});

it('stores a shared result card and returns it in the feed', function () {
    Sanctum::actingAs(User::factory()->create());
    $metadata = ['game' => 'blitz', 'score' => 12, 'streak' => ['best' => 4]];

    $id = $this->postJson('/api/v1/tier-lists', ['title' => 'My run', 'post_type' => 'game_result', 'metadata' => $metadata])
        ->assertCreated()
        ->assertJsonPath('data.post_type', 'game_result')
        ->assertJsonPath('data.metadata', $metadata)
        ->assertJsonPath('data.items', [])
        ->json('data.id');

    $this->getJson('/api/v1/tier-lists')->assertJsonPath('data.0.metadata', $metadata);

    // An edit that sends neither keeps the card what it was.
    $this->putJson("/api/v1/tier-lists/{$id}", ['title' => 'Renamed'])
        ->assertOk()
        ->assertJsonPath('data.post_type', 'game_result')
        ->assertJsonPath('data.metadata', $metadata);
});

it('keeps tier lists as standard posts and validates the new fields', function () {
    Sanctum::actingAs(User::factory()->create());
    $items = [['tier' => 'S', 'anime_id' => Anime::factory()->create()->id]];

    $this->postJson('/api/v1/tier-lists', ['title' => 'T', 'items' => $items])
        ->assertCreated()
        ->assertJsonPath('data.post_type', 'standard')
        ->assertJsonPath('data.metadata', null);

    $this->postJson('/api/v1/tier-lists', ['title' => 'T'])->assertJsonValidationErrors('items');
    $this->postJson('/api/v1/tier-lists', ['title' => 'T', 'post_type' => 'spam'])->assertJsonValidationErrors('post_type');
    $this->postJson('/api/v1/tier-lists', ['title' => 'T', 'post_type' => 'guild_license', 'metadata' => [1, 2]])
        ->assertJsonValidationErrors('metadata');
    $this->postJson('/api/v1/tier-lists', ['title' => 'T', 'post_type' => 'guild_license', 'metadata' => ['x' => str_repeat('a', 9000)]])
        ->assertJsonValidationErrors('metadata');

    expect(TierList::query()->count())->toBe(1);
});
