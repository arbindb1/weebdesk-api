<?php

use App\Models\Anime;
use App\Models\Character;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

function jikanAnime(int $id, array $overrides = []): array
{
    return $overrides + [
        'mal_id' => $id,
        'title' => "Anime $id",
        'title_english' => null,
        'images' => ['jpg' => ['large_image_url' => "https://img/$id.jpg"]],
        'type' => 'TV',
        'episodes' => 12,
        'score' => 8.5,
        'rank' => $id,
        'popularity' => $id,
        'members' => 1000 * $id,
        'favorites' => 10 * $id,
        'season' => 'fall',
        'year' => 2026,
    ];
}

function fakeJikan(): void
{
    Http::fake([
        '*/seasons/2026/fall*' => Http::response([
            'data' => [jikanAnime(1), jikanAnime(2)],
            'pagination' => ['has_next_page' => false],
        ]),
        '*/top/anime*' => Http::response([
            'data' => [jikanAnime(2), jikanAnime(3)],
            'pagination' => ['has_next_page' => false],
        ]),
        '*/anime/*/characters' => Http::response([
            'data' => [
                ['character' => ['mal_id' => 100, 'name' => 'Yuno', 'images' => ['jpg' => ['image_url' => 'x']]], 'role' => 'Main', 'favorites' => 500],
            ],
        ]),
        '*/characters/100' => Http::response(['data' => ['about' => 'A yandere who will stalk and murder anyone.']]),
    ]);
}

it('syncs seasonal and top anime without duplicating overlaps', function () {
    fakeJikan();

    $this->artisan('anime:sync', ['--delay' => 0, '--characters' => 0, '--top' => 2])->assertSuccessful();

    expect(Anime::count())->toBe(3);
    expect(Anime::where('mal_id', 1)->first()->is_seasonal)->toBeTrue();
    expect(Anime::where('mal_id', 1)->first()->is_top)->toBeFalse();

    $overlap = Anime::where('mal_id', 2)->first();
    expect($overlap->is_seasonal)->toBeTrue()->and($overlap->is_top)->toBeTrue();
});

it('syncs characters and derives red-flag tags', function () {
    fakeJikan();

    $this->artisan('anime:sync', ['--delay' => 0, '--characters' => 1, '--top' => 2])->assertSuccessful();

    $character = Character::where('mal_id', 100)->first();
    expect($character)->not->toBeNull()
        ->and($character->tags)->toContain('yandere', 'stalker', 'violent');
});

it('is idempotent across repeated runs', function () {
    fakeJikan();

    $this->artisan('anime:sync', ['--delay' => 0, '--characters' => 1, '--top' => 2])->assertSuccessful();
    $this->artisan('anime:sync', ['--delay' => 0, '--characters' => 1, '--top' => 2])->assertSuccessful();

    expect(Anime::count())->toBe(3)->and(Character::count())->toBe(1);
});

it('never blanks existing fields when the upstream payload is partial', function () {
    $anime = Anime::factory()->create([
        'mal_id' => 1, 'score' => 9.1, 'members' => 5000, 'episodes' => 24, 'image_url' => 'https://img/old.jpg',
        'r2_audio_1s' => 'audio/1_1s.mp3',
    ]);
    $character = Character::factory()->for($anime)->create([
        'mal_id' => 100, 'favorites' => 777, 'image_url' => 'https://img/c.jpg', 'tags' => ['yandere'],
        'r2_silhouette_url' => 'silhouettes/100.png',
    ]);

    Http::fake([
        '*/seasons/*' => Http::response(['data' => [], 'pagination' => ['has_next_page' => false]]),
        '*/top/anime*' => Http::response(['data' => [['mal_id' => 1, 'title' => 'Renamed', 'score' => null]], 'pagination' => ['has_next_page' => false]]),
        '*/anime/1/characters' => Http::response(['data' => [['character' => ['mal_id' => 100, 'name' => 'Yuno']]]]),
    ]);

    $this->artisan('anime:sync', ['--delay' => 0, '--top' => 1, '--characters' => 1])->assertSuccessful();

    expect($anime->refresh())
        ->title->toBe('Renamed')
        ->score->toEqual(9.1)
        ->members->toBe(5000)
        ->episodes->toBe(24)
        ->image_url->toBe('https://img/old.jpg')
        ->r2_audio_1s->toBe('audio/1_1s.mp3');

    expect($character->refresh())
        ->name->toBe('Yuno')
        ->favorites->toBe(777)
        ->image_url->toBe('https://img/c.jpg')
        ->tags->toBe(['yandere'])
        ->r2_silhouette_url->toBe('silhouettes/100.png');
});

it('fails with a non-zero exit code on a total outage and leaves records untouched', function () {
    Sleep::fake();
    Log::spy();
    $anime = Anime::factory()->create(['mal_id' => 1, 'score' => 9.1]);
    Http::fake(['*' => Http::response('down', 503)]);

    $this->artisan('anime:sync', ['--delay' => 0, '--top' => 1])->assertFailed();

    expect(Anime::count())->toBe(1)->and($anime->refresh()->score)->toEqual(9.1);
    Log::shouldHaveReceived('error')->withArgs(fn ($message, $counts) => $counts['failed'] === 2 && $counts['upserted'] === 0);
});

it('honors Retry-After on 429 and then succeeds', function () {
    Sleep::fake();
    Http::fake([
        '*/seasons/*' => Http::response(['data' => [], 'pagination' => ['has_next_page' => false]]),
        '*/top/anime*' => Http::sequence()
            ->push('slow down', 429, ['Retry-After' => '7'])
            ->push(['data' => [jikanAnime(1)], 'pagination' => ['has_next_page' => false]]),
    ]);

    $this->artisan('anime:sync', ['--delay' => 0, '--top' => 1, '--characters' => 0])->assertSuccessful();

    Sleep::assertSequence([Sleep::for(7000)->milliseconds()]);
    expect(Anime::count())->toBe(1);
});

it('backs off exponentially on 5xx without Retry-After, then gives up', function () {
    Sleep::fake();
    Http::fake([
        '*/seasons/*' => Http::response(['data' => [], 'pagination' => ['has_next_page' => false]]),
        '*/top/anime*' => Http::response('boom', 500),
    ]);

    $this->artisan('anime:sync', ['--delay' => 0, '--top' => 1, '--characters' => 0])->assertSuccessful();

    // 5 retries after the first attempt: 2s, 4s, 8s, 16s, 32s plus up to 1s jitter each.
    Sleep::assertSleptTimes(5);
    Http::assertSentCount(1 + 6);
});

it('paces requests with the delay option', function () {
    Sleep::fake();
    fakeJikan();

    $this->artisan('anime:sync', ['--delay' => 1100, '--top' => 2, '--characters' => 0])->assertSuccessful();

    Sleep::assertSlept(fn ($duration) => (int) $duration->totalMilliseconds === 1100, 2);
});

it('defaults to a delay under the Jikan 60 req/min limit', function () {
    $option = Artisan::all()['anime:sync']->getDefinition()->getOption('delay');

    expect((int) $option->getDefault())->toBeGreaterThanOrEqual(1000);
});

it('logs summary counts', function () {
    Log::spy();
    Http::fake([
        '*/seasons/*' => Http::response(['data' => [jikanAnime(1), ['mal_id' => null, 'title' => null]], 'pagination' => ['has_next_page' => false]]),
        '*/top/anime*' => Http::response('nope', 404),
    ]);

    $this->artisan('anime:sync', ['--delay' => 0, '--top' => 1, '--characters' => 0])->assertSuccessful();

    Log::shouldHaveReceived('info')->with('anime:sync finished', ['fetched' => 2, 'upserted' => 1, 'skipped' => 1, 'failed' => 1]);
});

it('respects the top limit', function () {
    Http::fake([
        '*/seasons/*' => Http::response(['data' => [], 'pagination' => ['has_next_page' => false]]),
        '*/top/anime*' => Http::response([
            'data' => [jikanAnime(1), jikanAnime(2), jikanAnime(3)],
            'pagination' => ['has_next_page' => true],
        ]),
    ]);

    $this->artisan('anime:sync', ['--delay' => 0, '--characters' => 0, '--top' => 2])->assertSuccessful();

    expect(Anime::count())->toBe(2);
});

it('syncs genre and studio names without blanking them on a partial payload', function () {

    Http::fake([
        '*/seasons/*' => Http::response(['data' => [], 'pagination' => ['has_next_page' => false]]),
        '*/top/anime*' => Http::sequence()
            ->push(['data' => [jikanAnime(1, [
                'genres' => [['mal_id' => 1, 'name' => 'Action'], ['mal_id' => 8, 'name' => 'Drama']],
                'studios' => [['mal_id' => 4, 'name' => 'Bones']],
            ])], 'pagination' => ['has_next_page' => false]])
            ->push(['data' => [jikanAnime(1, ['genres' => [], 'studios' => null])], 'pagination' => ['has_next_page' => false]])
            ->push(['data' => [jikanAnime(1)], 'pagination' => ['has_next_page' => false]]),
    ]);

    $this->artisan('anime:sync', ['--delay' => 0, '--top' => 1, '--characters' => 0])->assertSuccessful();

    expect(Anime::where('mal_id', 1)->first())
        ->genres->toBe(['Action', 'Drama'])
        ->studios->toBe(['Bones']);

    // Empty list, null, then absent keys: stored names survive all three.
    $this->artisan('anime:sync', ['--delay' => 0, '--top' => 1, '--characters' => 0])->assertSuccessful();
    $this->artisan('anime:sync', ['--delay' => 0, '--top' => 1, '--characters' => 0])->assertSuccessful();

    expect(Anime::where('mal_id', 1)->first())
        ->genres->toBe(['Action', 'Drama'])
        ->studios->toBe(['Bones']);
});
