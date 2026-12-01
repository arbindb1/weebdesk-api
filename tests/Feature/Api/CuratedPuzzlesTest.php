<?php

/*
 * Curated dailies: AniConnections and Emoji Plot.
 */

use App\Models\Anime;
use App\Models\ConnectionsAttempt;
use App\Models\ConnectionsPuzzle;
use App\Models\EmojiPlotPuzzle;
use Database\Seeders\CuratedPuzzlesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake();
    Http::preventStrayRequests();
    $this->travelTo(CuratedPuzzlesSeeder::FIRST_DATE.' 12:00:00');
    $this->seed(CuratedPuzzlesSeeder::class);
    $this->guestHeaders = guest();
});

afterEach(fn () => Http::assertNothingSent());

const CONNECTIONS_KEYS = ['drop_date', 'status', 'items', 'mistakes_left', 'solved', 'finished', 'solved_groups', 'groups'];
const CONNECTIONS_GROUP = ['title', 'difficulty', 'items'];
const EMOJI_KEYS = ['id', 'number', 'slots', 'correct', 'answer', 'drop_date', 'emojis', 'attempts_used', 'max_attempts', 'solved', 'finished', 'anime'];

/** @return list<list<string>> today's four item sets, in stored order */
function todaysGroups(): array
{
    return array_column(ConnectionsPuzzle::where('drop_date', today()->toDateString())->sole()->groups, 'items');
}

/** Three from one group plus one from another; `$n` varies the odd one out. */
function nearMiss(int $n = 0): array
{
    $groups = todaysGroups();

    return [...array_slice($groups[0], 0, 3), $groups[1][$n]];
}

function connect(array $items): TestResponse
{
    return test()->postJson('/api/v1/arcade/connections/guess', ['items' => $items], test()->guestHeaders);
}

function connectionsBoard(): TestResponse
{
    return test()->getJson('/api/v1/arcade/connections', test()->guestHeaders)->assertOk();
}

function emojiPlot(): TestResponse
{
    return test()->getJson('/api/v1/arcade/emoji-plot', test()->guestHeaders)->assertOk();
}

function plotGuess(string $guess): TestResponse
{
    return test()->postJson('/api/v1/arcade/emoji-plot/guess', ['guess' => $guess], test()->guestHeaders);
}

it('requires a guest uuid', function (string $method, string $uri) {
    $this->json($method, $uri)->assertStatus(400)->assertExactJsonStructure(['message']);
})->with([
    ['GET', '/api/v1/arcade/connections'],
    ['POST', '/api/v1/arcade/connections/guess'],
    ['GET', '/api/v1/arcade/emoji-plot'],
    ['POST', '/api/v1/arcade/emoji-plot/guess'],
]);

it('throttles both games', function (string $uri) {
    config(['rate_limits.arcade.per_guest' => 1]);

    $this->getJson($uri, $this->guestHeaders)->assertOk();
    $this->getJson($uri, $this->guestHeaders)->assertTooManyRequests();
})->with(['/api/v1/arcade/connections', '/api/v1/arcade/emoji-plot']);

/* ------------------------------------------------------------ seed data */

it('seeds fourteen well-formed days of each puzzle, idempotently', function () {
    $this->seed(CuratedPuzzlesSeeder::class);

    expect(ConnectionsPuzzle::count())->toBe(14)
        ->and(EmojiPlotPuzzle::count())->toBe(14)
        ->and(Anime::count())->toBe(14)
        ->and(EmojiPlotPuzzle::distinct()->count('anime_id'))->toBe(14);

    foreach (ConnectionsPuzzle::all() as $puzzle) {
        $items = array_merge(...array_column($puzzle->groups, 'items'));

        expect(array_column($puzzle->groups, 'difficulty'))->toBe([1, 2, 3, 4])
            ->and($items)->toHaveCount(16)
            ->and(array_unique(array_map(mb_strtolower(...), $items)))->toHaveCount(16, $puzzle->drop_date);

        foreach ($puzzle->groups as $group) {
            expect($group['items'])->toHaveCount(4);
        }
    }

    foreach (EmojiPlotPuzzle::all() as $puzzle) {
        expect($puzzle->emojis)->toHaveCount(6);
    }
});

it('leaves an already synced anime untouched when seeding', function () {
    Anime::where('mal_id', 1535)->update(['title' => 'Synced title']);

    $this->seed(CuratedPuzzlesSeeder::class);

    expect(Anime::where('mal_id', 1535)->sole()->title)->toBe('Synced title');
});

it('cycles through the set on dates without a puzzle of their own', function (int $offset, int $sameAsDay) {
    $date = today()->addDays($sameAsDay)->toDateString();
    $expected = ConnectionsPuzzle::where('drop_date', $date)->sole();
    $emoji = EmojiPlotPuzzle::where('drop_date', $date)->sole();
    $this->travel($offset)->days();

    expect(connectionsBoard()->json('data.items'))
        ->toEqualCanonicalizing(array_merge(...array_column($expected->groups, 'items')));
    emojiPlot()->assertJsonPath('data.emojis', array_slice($emoji->emojis, 0, 3));
})->with([
    'first day after the set' => [14, 0],
    'far future' => [14 * 30 + 5, 5],
    'day before the set' => [-1, 13],
]);

it('returns 503 when nothing has been seeded', function (string $uri) {
    ConnectionsPuzzle::query()->delete();
    EmojiPlotPuzzle::query()->delete();

    $this->getJson($uri, $this->guestHeaders)->assertStatus(503);
})->with(['/api/v1/arcade/connections', '/api/v1/arcade/emoji-plot']);

/* ------------------------------------------------------------ connections */

it('serves a shuffled board without leaking groups', function () {
    $response = connectionsBoard()
        ->assertExactJsonStructure(['data' => CONNECTIONS_KEYS])
        ->assertJsonPath('data.status', null)
        ->assertJsonPath('data.mistakes_left', 4)
        ->assertJsonPath('data.finished', false)
        ->assertJsonPath('data.solved_groups', [])
        ->assertJsonPath('data.groups', null)
        ->assertDontSee('Straw Hat')
        ->assertDontSee('difficulty');

    $items = $response->json('data.items');

    expect($items)->toHaveCount(16)
        ->and($items)->not->toBe(array_merge(...todaysGroups()))
        ->and(connectionsBoard()->json('data.items'))->toBe($items);
});

it('reveals only the solved group on a correct guess, in any order or case', function () {
    $group = todaysGroups()[2];

    connect(array_map(mb_strtoupper(...), array_reverse($group)))
        ->assertOk()
        ->assertJsonStructure(['data' => ['solved_groups' => ['*' => CONNECTIONS_GROUP]]])
        ->assertJsonPath('data.status', 'correct')
        ->assertJsonPath('data.mistakes_left', 4)
        ->assertJsonCount(1, 'data.solved_groups')
        ->assertJsonPath('data.solved_groups.0.items', $group)
        ->assertJsonPath('data.solved_groups.0.difficulty', 3)
        ->assertJsonPath('data.groups', null)
        ->assertDontSee('Straw Hat');

    // Progress persists, and solved items leave the board.
    connectionsBoard()
        ->assertJsonCount(1, 'data.solved_groups')
        ->assertJsonCount(12, 'data.items');
});

it('tells a near miss apart from a wrong guess', function () {
    $groups = todaysGroups();

    connect(nearMiss())
        ->assertJsonPath('data.status', 'one_away')
        ->assertJsonPath('data.mistakes_left', 3)
        ->assertJsonPath('data.solved_groups', [])
        ->assertJsonPath('data.groups', null);

    // Two and two.
    connect([$groups[0][0], $groups[0][1], $groups[1][0], $groups[1][1]])
        ->assertJsonPath('data.status', 'wrong')
        ->assertJsonPath('data.mistakes_left', 2);

    // One from each.
    connect(array_column($groups, 0))
        ->assertJsonPath('data.status', 'wrong')
        ->assertJsonPath('data.mistakes_left', 1);
});

it('ends after four mistakes and only then reveals everything', function () {
    foreach (range(0, 2) as $n) {
        connect(nearMiss($n))->assertJsonPath('data.finished', false)->assertJsonPath('data.groups', null);
    }

    connect(nearMiss(3))
        ->assertJsonPath('data.mistakes_left', 0)
        ->assertJsonPath('data.finished', true)
        ->assertJsonPath('data.solved', false)
        ->assertJsonPath('data.items', [])
        ->assertJsonStructure(['data' => ['groups' => ['*' => CONNECTIONS_GROUP]]])
        ->assertJsonCount(4, 'data.groups');

    connect(todaysGroups()[0])->assertStatus(422)->assertJsonPath('message', 'This puzzle is already finished.');
    connectionsBoard()->assertJsonCount(4, 'data.groups');

    // Another guest still sees nothing.
    $this->getJson('/api/v1/arcade/connections', guest())->assertJsonPath('data.groups', null);
});

it('finishes as solved once all four groups are found', function () {
    foreach (todaysGroups() as $group) {
        $response = connect($group)->assertJsonPath('data.status', 'correct');
    }

    $response->assertJsonPath('data.solved', true)
        ->assertJsonPath('data.finished', true)
        ->assertJsonPath('data.mistakes_left', 4)
        ->assertJsonCount(4, 'data.solved_groups')
        ->assertJsonCount(4, 'data.groups');
});

it('does not charge for a repeated guess', function () {
    connect(nearMiss())->assertOk();

    connect(array_reverse(nearMiss()))->assertStatus(422)->assertJsonPath('message', 'You already guessed those four.');

    connectionsBoard()->assertJsonPath('data.mistakes_left', 3);
});

it('rejects invalid guesses without spending a mistake', function (Closure $items) {
    $groups = todaysGroups();
    connect($groups[3])->assertOk();

    connect($items($groups))->assertStatus(422);

    expect(ConnectionsAttempt::sole()->guesses_used)->toBe(1)
        ->and(ConnectionsAttempt::sole()->mistakes)->toBe(0);
})->with([
    'three items' => [fn (array $g) => array_slice($g[0], 0, 3)],
    'duplicate item' => [fn (array $g) => [$g[0][0], mb_strtoupper($g[0][0]), $g[0][1], $g[0][2]]],
    'unknown item' => [fn (array $g) => [...array_slice($g[0], 0, 3), 'Nobody']],
    'already solved item' => [fn (array $g) => [...array_slice($g[0], 0, 3), $g[3][0]]],
    'non-string item' => [fn (array $g) => [...array_slice($g[0], 0, 3), 5]],
]);

it('starts a fresh board the next day', function () {
    connect(nearMiss())->assertOk();
    $this->travel(1)->days();

    connectionsBoard()->assertJsonPath('data.mistakes_left', 4);
});

/* ------------------------------------------------------------ emoji plot */

it('shows three emojis and no answer at the start', function () {
    emojiPlot()
        ->assertExactJsonStructure(['data' => EMOJI_KEYS])
        ->assertJsonPath('data.emojis', ['🧠', '⚖️', '🍰'])
        ->assertJsonPath('data.attempts_used', 0)
        ->assertJsonPath('data.max_attempts', 6)
        ->assertJsonPath('data.anime', null)
        ->assertDontSee('Death Note');
});

it('reveals one more emoji per wrong guess, up to six, then the answer', function () {
    foreach ([4, 5, 6, 6, 6] as $i => $shown) {
        plotGuess('Naruto')
            ->assertOk()
            ->assertJsonCount($shown, 'data.emojis')
            ->assertJsonPath('data.attempts_used', $i + 1)
            ->assertJsonPath('data.finished', false)
            ->assertJsonPath('data.anime', null)
            ->assertDontSee('Death Note');
    }

    plotGuess('Naruto')
        ->assertJsonPath('data.finished', true)
        ->assertJsonPath('data.solved', false)
        ->assertJsonPath('data.anime.title', 'Death Note');

    plotGuess('Death Note')->assertStatus(422);
    emojiPlot()->assertJsonPath('data.anime.title', 'Death Note');
});

it('accepts the romaji or English title and stops revealing once solved', function (string $guess) {
    $this->travel(1)->days();
    plotGuess('Naruto')->assertOk();

    plotGuess($guess)
        ->assertJsonPath('data.solved', true)
        ->assertJsonPath('data.finished', true)
        ->assertJsonCount(4, 'data.emojis')
        ->assertJsonPath('data.anime.title', 'Shingeki no Kyojin');
})->with(['shingeki no kyojin', 'Attack on Titan!']);

it('requires a guess', function () {
    plotGuess('')->assertStatus(422)->assertJsonValidationErrors('guess');
    emojiPlot()->assertJsonPath('data.attempts_used', 0);
});
