<?php

use App\Models\Anime;
use App\Models\Character;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

function bulkSyncPage(bool $hasNext = false): array
{
    return ['data' => ['Page' => [
        'pageInfo' => ['hasNextPage' => $hasNext],
        'media' => [
            [
                'id' => 1, 'idMal' => 1535, 'format' => 'TV',
                'title' => ['romaji' => 'Death Note', 'english' => 'Death Note'],
                'synonyms' => ['DN', 'デスノート', 'Death Note'],
                'seasonYear' => 2006, 'episodes' => 37, 'averageScore' => 84, 'popularity' => 12345,
                'genres' => ['Mystery', 'Thriller'],
                'studios' => ['nodes' => [['name' => 'Madhouse']]],
                'coverImage' => ['extraLarge' => 'https://img.test/dn.jpg', 'large' => null],
                'characters' => ['edges' => [
                    ['role' => 'MAIN', 'node' => ['id' => 80, 'name' => ['full' => 'Light Yagami'], 'image' => ['large' => 'https://img.test/light.jpg'], 'favourites' => 5000, 'description' => null]],
                    ['role' => 'SUPPORTING', 'node' => ['id' => 81, 'name' => ['full' => 'Ghost'], 'image' => ['large' => 'https://s4.anilist.co/character/large/default.jpg'], 'favourites' => 1, 'description' => null]],
                ]],
            ],
            [
                'id' => 2, 'idMal' => null, 'format' => 'TV',
                'title' => ['romaji' => 'No MAL Id', 'english' => null],
                'coverImage' => ['extraLarge' => 'https://img.test/x.jpg'],
                'characters' => ['edges' => []],
            ],
        ],
    ]]];
}

beforeEach(fn () => Sleep::fake());

it('parses a page and upserts anime, characters, aliases and a fallback hint', function () {
    Http::fake(['graphql.anilist.co' => Http::response(bulkSyncPage())]);

    $this->artisan('anime:bulk-sync', ['--pages' => 1])
        ->expectsOutputToContain('Synced 1 anime, 1 characters')
        ->assertSuccessful();

    $anime = Anime::firstWhere('mal_id', 1535);
    expect($anime->title)->toBe('Death Note')
        ->and($anime->year)->toBe(2006)
        ->and((float) $anime->score)->toBe(8.4)
        ->and($anime->genres)->toBe(['Mystery', 'Thriller'])
        ->and($anime->studios)->toBe(['Madhouse'])
        ->and($anime->aliases)->toBe(['DN'])
        ->and($anime->abstract_hint)->toContain('2006', 'Madhouse', 'Light Yagami')
        ->and($anime->abstract_hint)->not->toContain('Death Note');

    expect(Character::count())->toBe(1);
    Http::assertSentCount(1);
});

it('is idempotent and keeps a custom hint', function () {
    Http::fake(['graphql.anilist.co' => Http::response(bulkSyncPage())]);

    $this->artisan('anime:bulk-sync', ['--pages' => 1])->assertSuccessful();
    Anime::where('mal_id', 1535)->update(['abstract_hint' => 'Custom hint']);
    $this->artisan('anime:bulk-sync', ['--pages' => 1])->assertSuccessful();

    expect(Anime::count())->toBe(1)
        ->and(Character::count())->toBe(1)
        ->and(Anime::first()->abstract_hint)->toBe('Custom hint');
});

it('retries on 429 honouring Retry-After, then succeeds', function () {
    Http::fake(['graphql.anilist.co' => Http::sequence()
        ->push('rate limited', 429, ['Retry-After' => '7'])
        ->push('oops', 503)
        ->push(bulkSyncPage())]);

    $this->artisan('anime:bulk-sync', ['--pages' => 1])->assertSuccessful();

    Http::assertSentCount(3);
    Sleep::assertSlept(fn ($duration) => $duration->totalSeconds === 7.0, 1);
    expect(Anime::count())->toBe(1);
});

it('fails with a resume hint after exhausting retries', function () {
    Http::fake(['graphql.anilist.co' => Http::response('nope', 429)]);

    $this->artisan('anime:bulk-sync', ['--pages' => 1, '--start-page' => 3])
        ->expectsOutputToContain('--start-page=3')
        ->assertFailed();

    Http::assertSentCount(4);
    expect(Anime::count())->toBe(0);
});
