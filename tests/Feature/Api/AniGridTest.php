<?php

/*
 * AniGrid: 3x3 grid of row x column constraints, guest boards, rarity.
 */

use App\Models\AniGridBoard;
use App\Models\AniGridPick;
use App\Models\AniGridPuzzle;
use App\Models\Anime;
use App\Services\AniGridConstraint;
use App\Services\AniGridGenerator;
use App\Services\AniGridService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake();
    Http::preventStrayRequests();
    $this->freezeTime();
    $this->guestHeaders = guest();
});

afterEach(fn () => Http::assertNothingSent());

const ANIGRID_CONSTRAINT = ['type', 'value', 'label'];
const ANIGRID_BOARD = [
    'guesses_used', 'guesses_left',
    'cells' => ['*' => ['row', 'col', 'anime', 'rarity_percent']],
];

/** Rows: Action, Romance, 2010s. Cols: Bones, Score 8.5+, 24+ episodes. */
function fixedGrid(): void
{
    DB::table('anigrid_puzzles')->insert([
        'drop_date' => today()->toDateString(),
        'rows' => json_encode([
            ['type' => 'genre', 'value' => 'Action'],
            ['type' => 'genre', 'value' => 'Romance'],
            ['type' => 'decade', 'value' => '2010s'],
        ]),
        'cols' => json_encode([
            ['type' => 'studio', 'value' => 'Bones'],
            ['type' => 'min_score', 'value' => '8.5+'],
            ['type' => 'min_episodes', 'value' => '24+'],
        ]),
    ]);
}

/** @param  array<string, mixed>  $attributes */
function gridAnime(array $attributes): Anime
{
    return Anime::factory()->create($attributes + ['genres' => null, 'studios' => null, 'year' => null, 'episodes' => null]);
}

function fma(): Anime
{
    return gridAnime(['genres' => ['Action', 'Drama'], 'studios' => ['Bones'], 'score' => 9.1, 'episodes' => 64, 'year' => 2009]);
}

function mob(): Anime
{
    return gridAnime(['genres' => ['Action', 'Comedy'], 'studios' => ['Bones'], 'score' => 8.5, 'episodes' => 12, 'year' => 2016]);
}

/** @param  array<string, mixed>  $body */
function anigridGuess(array $body, ?array $headers = null): TestResponse
{
    return test()->postJson('/api/v1/arcade/anigrid/guess', $body, $headers ?? test()->guestHeaders);
}

/** A varied library: every genre x studio x decade mix has several titles. */
function seedLibrary(): void
{
    $genres = ['Action', 'Comedy', 'Drama', 'Romance'];
    $studios = ['Bones', 'Madhouse', 'MAPPA'];

    for ($i = 0; $i < 72; $i++) {
        gridAnime([
            'genres' => [$genres[$i % 4], $genres[($i + 1) % 4]],
            'studios' => [$studios[$i % 3]],
            'year' => [1998, 2005, 2014, 2021][intdiv($i, 3) % 4],
            'score' => [7.2, 7.8, 8.3, 8.7, 9.1][$i % 5],
            'episodes' => [12, 26, 64][intdiv($i, 4) % 3],
        ]);
    }
}

it('requires a guest uuid', function (string $method, string $uri) {
    $this->json($method, $uri)->assertStatus(400)->assertExactJsonStructure(['message']);
})->with([
    ['GET', '/api/v1/arcade/anigrid'],
    ['POST', '/api/v1/arcade/anigrid/guess'],
]);

/* ------------------------------------------------------------ show */

it('returns today\'s constraints and an empty board', function () {
    fixedGrid();

    $this->getJson('/api/v1/arcade/anigrid', guest())
        ->assertOk()
        ->assertExactJsonStructure(['data' => [
            'drop_date',
            'rows' => ['*' => ANIGRID_CONSTRAINT],
            'cols' => ['*' => ANIGRID_CONSTRAINT],
            'board' => ANIGRID_BOARD,
        ]])
        ->assertJsonPath('data.drop_date', today()->toDateString())
        ->assertJsonPath('data.rows.0', ['type' => 'genre', 'value' => 'Action', 'label' => 'Action'])
        ->assertJsonPath('data.cols.1', ['type' => 'min_score', 'value' => '8.5+', 'label' => 'Score 8.5+'])
        ->assertJsonPath('data.cols.2', ['type' => 'min_episodes', 'value' => '24+', 'label' => '24+ episodes'])
        ->assertJsonPath('data.board.guesses_used', 0)
        ->assertJsonPath('data.board.guesses_left', 9)
        ->assertJsonCount(9, 'data.board.cells')
        ->assertJsonPath('data.board.cells.5', ['row' => 1, 'col' => 2, 'anime' => null, 'rarity_percent' => null]);
});

it('generates a valid grid on first visit and keeps it for the day', function () {
    seedLibrary();

    $first = $this->getJson('/api/v1/arcade/anigrid', guest())->assertOk();
    $second = $this->getJson('/api/v1/arcade/anigrid', guest())->assertOk();

    expect(AniGridPuzzle::count())->toBe(1)
        ->and($second->json('data.rows'))->toBe($first->json('data.rows'))
        ->and($second->json('data.cols'))->toBe($first->json('data.cols'));

    $rows = array_map(fn ($c) => AniGridConstraint::fromArray($c), $first->json('data.rows'));
    $cols = array_map(fn ($c) => AniGridConstraint::fromArray($c), $first->json('data.cols'));
    $library = Anime::all();

    foreach ($rows as $row) {
        foreach ($cols as $col) {
            $matches = $library->filter(fn (Anime $a) => $row->matches($a) && $col->matches($a));
            expect($matches->count())->toBeGreaterThanOrEqual(AniGridGenerator::MIN_PER_CELL, "{$row->key()} x {$col->key()}");
            expect($row->conflictsWith($col))->toBeFalse();
        }
    }

    $keys = array_map(fn (AniGridConstraint $c) => $c->key(), [...$rows, ...$cols]);
    expect(array_unique($keys))->toHaveCount(6);
});

it('generates the same grid for the same date and data', function () {
    seedLibrary();
    $generator = app(AniGridGenerator::class);

    $key = fn (array $grid) => array_map(fn (AniGridConstraint $c) => $c->key(), [...$grid['rows'], ...$grid['cols']]);

    expect($key($generator->generate('2026-11-29')))->toBe($key($generator->generate('2026-11-29')));
});

it('returns 503 when the library cannot support a grid', function () {
    Anime::factory()->count(5)->create();

    $this->getJson('/api/v1/arcade/anigrid', guest())->assertStatus(503);
    expect(AniGridPuzzle::count())->toBe(0);
});

/* ------------------------------------------------------------ constraints */

it('matches each constraint type at its boundaries', function (array $constraint, array $attributes, bool $expected) {
    $anime = new Anime($attributes + ['genres' => null, 'studios' => null, 'year' => null, 'score' => null, 'episodes' => null]);

    expect(AniGridConstraint::fromArray($constraint)->matches($anime))->toBe($expected);
})->with([
    'decade start' => [['type' => 'decade', 'value' => '2010s'], ['year' => 2010], true],
    'decade end' => [['type' => 'decade', 'value' => '2010s'], ['year' => 2019], true],
    'next decade' => [['type' => 'decade', 'value' => '2010s'], ['year' => 2020], false],
    'no year' => [['type' => 'decade', 'value' => '2010s'], [], false],
    'score equal' => [['type' => 'min_score', 'value' => '8.5+'], ['score' => 8.5], true],
    'score below' => [['type' => 'min_score', 'value' => '8.5+'], ['score' => 8.49], false],
    'episodes equal' => [['type' => 'min_episodes', 'value' => '24+'], ['episodes' => 24], true],
    'episodes unknown' => [['type' => 'min_episodes', 'value' => '24+'], [], false],
    'genre' => [['type' => 'genre', 'value' => 'Action'], ['genres' => ['Drama', 'Action']], true],
    'genre is case-exact' => [['type' => 'genre', 'value' => 'Action'], ['genres' => ['action']], false],
    'studio' => [['type' => 'studio', 'value' => 'Bones'], ['studios' => ['Bones']], true],
    'missing studio' => [['type' => 'studio', 'value' => 'Bones'], ['studios' => ['MAPPA']], false],
]);

it('rejects malformed stored constraints', function (array $constraint) {
    AniGridConstraint::fromArray($constraint);
})->throws(InvalidArgumentException::class)->with([
    [['type' => 'decade', 'value' => '2015s']],
    [['type' => 'min_score', 'value' => 'high']],
    [['type' => 'genre', 'value' => '']],
    [['type' => 'season', 'value' => 'fall']],
]);

/* ------------------------------------------------------------ guesses */

it('accepts an anime that matches both constraints', function () {
    fixedGrid();
    $fma = fma();

    anigridGuess(['row' => 0, 'col' => 2, 'anime_id' => $fma->id])
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['correct', 'rarity_percent', 'board' => ANIGRID_BOARD]])
        ->assertJsonPath('data.correct', true)
        ->assertJsonPath('data.rarity_percent', 100)
        ->assertJsonPath('data.board.guesses_used', 1)
        ->assertJsonPath('data.board.guesses_left', 8)
        ->assertJsonPath('data.board.cells.2.anime', ['id' => $fma->id, 'title' => $fma->title, 'title_english' => $fma->title_english ?: $fma->title, 'title_japanese' => $fma->title, 'title_romaji' => $fma->title, 'image_url' => $fma->image_url])
        ->assertJsonPath('data.board.cells.2.rarity_percent', 100);

    expect(AniGridPick::where(['cell_index' => 2, 'anime_id' => $fma->id])->value('picks_count'))->toBe(1);

    // The board persists for the same guest.
    $this->getJson('/api/v1/arcade/anigrid', $this->guestHeaders)
        ->assertJsonPath('data.board.guesses_used', 1)
        ->assertJsonPath('data.board.cells.2.anime.id', $fma->id);
});

it('rejects an anime that fails either constraint and spends a guess', function (int $row, int $col) {
    fixedGrid();
    $mob = mob(); // Action, Bones, 8.5, 12 eps, 2016

    anigridGuess(['row' => $row, 'col' => $col, 'anime_id' => $mob->id])
        ->assertOk()
        ->assertJsonPath('data.correct', false)
        ->assertJsonPath('data.rarity_percent', null)
        ->assertJsonPath('data.board.guesses_used', 1)
        ->assertJsonPath('data.board.cells.'.($row * 3 + $col).'.anime', null);

    expect(AniGridPick::count())->toBe(0);
})->with([
    'fails the column (12 eps < 24)' => [0, 2],
    'fails the row (not Romance)' => [1, 0],
    'fails both' => [1, 2],
]);

it('rejects the same anime twice on one board without spending a guess', function () {
    fixedGrid();
    $mob = mob(); // fits (0,0) and (0,1)

    anigridGuess(['row' => 0, 'col' => 0, 'anime_id' => $mob->id])->assertJsonPath('data.correct', true);

    anigridGuess(['row' => 0, 'col' => 1, 'anime_id' => $mob->id])
        ->assertStatus(422)
        ->assertJsonPath('message', 'That anime is already on your board.');

    expect(AniGridBoard::sole()->guesses_used)->toBe(1)
        ->and(AniGridPick::sum('picks_count'))->toEqual(1);

    // Another guest may still pick it.
    anigridGuess(['row' => 0, 'col' => 1, 'anime_id' => $mob->id], guest())->assertJsonPath('data.correct', true);
});

it('rejects a guess on a filled cell', function () {
    fixedGrid();
    $fma = fma();
    $mob = mob();

    anigridGuess(['row' => 0, 'col' => 0, 'anime_id' => $mob->id])->assertJsonPath('data.correct', true);
    anigridGuess(['row' => 0, 'col' => 0, 'anime_id' => $fma->id])
        ->assertStatus(422)
        ->assertJsonPath('message', 'That cell is already filled.');
});

it('ends the board after nine guesses', function () {
    fixedGrid();
    $miss = gridAnime(['genres' => ['Comedy'], 'score' => 6.0]);

    foreach (range(0, 8) as $i) {
        anigridGuess(['row' => intdiv($i, 3), 'col' => $i % 3, 'anime_id' => $miss->id])->assertJsonPath('data.correct', false);
    }

    anigridGuess(['row' => 0, 'col' => 0, 'anime_id' => fma()->id])
        ->assertStatus(422)
        ->assertJsonPath('message', 'This grid is already finished.');

    $this->getJson('/api/v1/arcade/anigrid', $this->guestHeaders)->assertJsonPath('data.board.guesses_left', 0);
});

it('validates guess input', function (array $body, array $errors) {
    fixedGrid();
    $body += ['row' => 0, 'col' => 0, 'anime_id' => fma()->id];

    anigridGuess(array_filter($body, fn ($v) => $v !== null))
        ->assertStatus(422)
        ->assertJsonValidationErrors($errors);

    expect(AniGridBoard::count())->toBe(0);
})->with([
    'row too high' => [['row' => 3], ['row']],
    'negative col' => [['col' => -1], ['col']],
    'non-integer row' => [['row' => 'a'], ['row']],
    'unknown anime' => [['anime_id' => 999999], ['anime_id']],
    'missing anime' => [['anime_id' => null], ['anime_id']],
]);

/* ------------------------------------------------------------ rarity */

it('computes rarity as this pick\'s share of correct picks for the cell', function () {
    fixedGrid();
    $fma = fma();
    $mob = mob();
    $date = today()->toDateString();

    // Cell 0 (Action x Bones): 3 earlier picks of FMA, 1 of Mob. Another cell's picks don't count.
    DB::table('anigrid_picks')->insert([
        ['drop_date' => $date, 'cell_index' => 0, 'anime_id' => $fma->id, 'picks_count' => 3],
        ['drop_date' => $date, 'cell_index' => 0, 'anime_id' => $mob->id, 'picks_count' => 1],
        ['drop_date' => $date, 'cell_index' => 1, 'anime_id' => $fma->id, 'picks_count' => 50],
        ['drop_date' => today()->subDay()->toDateString(), 'cell_index' => 0, 'anime_id' => $mob->id, 'picks_count' => 50],
    ]);

    // FMA: 4 of 5 = 80%.
    anigridGuess(['row' => 0, 'col' => 0, 'anime_id' => $fma->id])->assertJsonPath('data.rarity_percent', 80);

    // Mob: 2 of 6 = 33.3%.
    anigridGuess(['row' => 0, 'col' => 0, 'anime_id' => $mob->id], guest())->assertJsonPath('data.rarity_percent', 33.3);

    // The first guest's board shows the live figure: FMA is now 4 of 6.
    $this->getJson('/api/v1/arcade/anigrid', $this->guestHeaders)->assertJsonPath('data.board.cells.0.rarity_percent', 66.7);
});

it('rounds rarity to one decimal and handles an empty cell', function (int $picks, int $total, float $expected) {
    expect(AniGridService::rarity($picks, $total))->toBe($expected);
})->with([
    [1, 3, 33.3],
    [2, 3, 66.7],
    [1, 1, 100.0],
    [1, 8, 12.5],
    [0, 0, 0.0],
]);

it('keeps picks per date so yesterday\'s board stays separate', function () {
    fixedGrid();
    $uuid = (string) Str::uuid();
    $fma = fma();

    anigridGuess(['row' => 0, 'col' => 2, 'anime_id' => $fma->id], ['X-Guest-UUID' => $uuid])->assertJsonPath('data.correct', true);

    $this->travel(1)->days();
    DB::table('anigrid_puzzles')->insert([
        'drop_date' => today()->toDateString(),
        'rows' => DB::table('anigrid_puzzles')->value('rows'),
        'cols' => DB::table('anigrid_puzzles')->value('cols'),
    ]);

    $this->getJson('/api/v1/arcade/anigrid', ['X-Guest-UUID' => $uuid])
        ->assertJsonPath('data.board.guesses_used', 0)
        ->assertJsonPath('data.board.cells.2.anime', null);
});

it('pre-generates a grid from the command without replacing an existing one', function () {
    seedLibrary();

    $this->artisan('anigrid:generate', ['--date' => '2026-12-01'])->assertSuccessful();
    $rows = AniGridPuzzle::where('drop_date', '2026-12-01')->sole()->rows;

    $this->artisan('anigrid:generate', ['--date' => '2026-12-01'])->assertSuccessful();
    expect(AniGridPuzzle::where('drop_date', '2026-12-01')->sole()->rows)->toBe($rows);
});

it('fails the command when the library is too small', function () {
    $this->artisan('anigrid:generate')->assertFailed();
});
