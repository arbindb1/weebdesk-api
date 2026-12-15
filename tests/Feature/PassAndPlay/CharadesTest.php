<?php

/*
 * Pass & Play: Anime Forehead Charades deck.
 */

use App\Models\Anime;
use App\Models\Character;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const CHARADE_CARDS = '/api/v1/pass-and-play/charades/cards';

function charadeCards(string $query = ''): array
{
    return test()->getJson(CHARADE_CARDS.$query, guest())->assertOk()->json('data');
}

test('the default fetch returns a mixed easy deck of normalized cards', function () {
    // 30 characters, each with its own anime, so both halves can be filled.
    Character::factory()->count(30)->create();

    $response = $this->getJson(CHARADE_CARDS, guest())
        ->assertOk()
        ->assertJsonCount(40, 'data')
        ->assertJsonStructure([
            'data' => ['*' => ['id', 'type', 'label', 'subtitle', 'image_url']],
            'meta' => ['total', 'deck', 'difficulty', 'available_decks' => ['*' => ['key', 'label']]],
        ])
        ->assertJsonPath('meta.total', 40)
        ->assertJsonPath('meta.deck', 'mixed')
        ->assertJsonPath('meta.difficulty', 'easy')
        ->assertJsonCount(5, 'meta.available_decks');

    expect(array_count_values(array_column($response->json('data'), 'type')))
        ->toEqual(['anime' => 20, 'character' => 20])
        ->and(array_unique(array_column($response->json('data'), 'id')))->toHaveCount(40);
});

test('single-type decks return only that type, preferring English titles', function () {
    $anime = Anime::factory()->create([
        'title' => 'Shingeki no Kyojin', 'title_english' => 'Attack on Titan', 'year' => 2013,
    ]);
    $character = Character::factory()->for($anime)->create(['name' => 'Levi Ackerman']);

    expect(charadeCards('?deck=popular_anime'))->toBe([[
        'id' => "anime_{$anime->id}", 'type' => 'anime', 'label' => 'Attack on Titan',
        'subtitle' => '2013 • TV', 'image_url' => $anime->image_url,
        'title_english' => 'Attack on Titan', 'title_japanese' => 'Shingeki no Kyojin', 'title_romaji' => 'Shingeki no Kyojin',
    ]])->and(charadeCards('?deck=iconic_characters'))->toBe([[
        'id' => "character_{$character->id}", 'type' => 'character', 'label' => 'Levi Ackerman',
        'subtitle' => 'Attack on Titan', 'image_url' => $character->image_url,
        'title_english' => 'Attack on Titan', 'title_japanese' => 'Shingeki no Kyojin', 'title_romaji' => 'Shingeki no Kyojin',
    ]]);
});

test('the genre and movie decks filter anime', function () {
    Anime::factory()->create(['title' => 'Fighter', 'genres' => ['Action', 'Drama']]);
    Anime::factory()->create(['title' => 'Film', 'type' => 'Movie', 'genres' => ['Drama']]);
    Anime::factory()->create(['title' => 'Unsynced', 'genres' => null]);

    expect(array_column(charadeCards('?deck=shonen_action'), 'label'))->toBe(['Fighter'])
        ->and(array_column(charadeCards('?deck=movies'), 'label'))->toBe(['Film']);
});

test('easy only draws from the 150 most popular, ranking missing counts last', function () {
    Anime::factory()->count(150)->create(['members' => 5000]);
    Anime::factory()->create(['title' => 'Obscure', 'members' => 10]);
    Anime::factory()->create(['title' => 'Uncounted', 'members' => null, 'favorites' => null]);

    expect(array_column(charadeCards('?deck=popular_anime&count=80'), 'label'))
        ->toHaveCount(80)
        ->not->toContain('Obscure', 'Uncounted');
});

test('it rejects invalid query values', function (string $query, string $field) {
    $this->getJson(CHARADE_CARDS.$query, guest())->assertUnprocessable()->assertJsonValidationErrorFor($field);
})->with([
    'unknown deck' => ['?deck=mecha', 'deck'],
    'unknown difficulty' => ['?difficulty=brutal', 'difficulty'],
    'count too low' => ['?count=9', 'count'],
    'count too high' => ['?count=81', 'count'],
]);
