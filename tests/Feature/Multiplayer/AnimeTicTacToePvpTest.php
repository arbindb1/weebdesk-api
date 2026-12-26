<?php

use App\Events\Multiplayer\MatchFound;
use App\Events\Multiplayer\RoomStateChanged;
use App\Events\Multiplayer\RoomUpdated;
use App\Events\Multiplayer\TicTacToe\TicTacToeCellClaimed;
use App\Events\Multiplayer\TicTacToe\TicTacToeFinished;
use App\Events\Multiplayer\TicTacToe\TicTacToeTurnMissed;
use App\Events\Multiplayer\TicTacToe\TicTacToeTurnStarted;
use App\Models\Anime;
use App\Models\GameRoom;
use App\Models\MatchRecord;
use App\Models\PlayerProgression;
use App\Services\AnimeTicTacToeBoardGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

const TT_BASE = '/api/v1/multiplayer/rooms';

const TT_ROWS = ['Action', 'Comedy', 'Drama'];
const TT_YEARS = [2021, 2015, 2005];

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-26 12:00:00', 'UTC'));
    // Cell idx = row*3 + col: two anime that fit exactly (genre of the row, era of the column).
    for ($idx = 0; $idx < 9; $idx++) {
        foreach (['a', 'b'] as $suffix) {
            Anime::factory()->create([
                'title' => "Cell{$idx}{$suffix}", 'genres' => [TT_ROWS[intdiv($idx, 3)]], 'studios' => ['Studio X'],
                'year' => TT_YEARS[$idx % 3], 'score' => 6.0, 'episodes' => null, 'popularity' => $idx + 1,
            ]);
        }
    }
    Anime::factory()->create(['title' => 'Wrongfit', 'genres' => ['Romance'], 'studios' => ['Studio X'], 'year' => 2015, 'score' => 6.0, 'episodes' => null]);
    Event::fake([
        TicTacToeTurnStarted::class, TicTacToeCellClaimed::class, TicTacToeTurnMissed::class, TicTacToeFinished::class,
        MatchFound::class, RoomUpdated::class, RoomStateChanged::class,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

function ttGuest(int $elo = 1000): array
{
    $uuid = (string) Str::uuid();

    return [['X-Guest-UUID' => $uuid], PlayerProgression::create(['guest_uuid' => $uuid, 'elo_rating' => $elo])];
}

function ttAdvance(int $seconds): void
{
    Carbon::setTestNow(Carbon::now()->addSeconds($seconds));
}

function ttRoom(string $code): GameRoom
{
    return GameRoom::where('code', $code)->firstOrFail();
}

function ttId(string $title): int
{
    return Anime::where('title', $title)->firstOrFail()->id;
}

function ttTick($test, string $code, array $headers)
{
    return $test->postJson(TT_BASE."/{$code}/tic-tac-toe/tick", [], $headers);
}

function ttMove($test, string $code, array $headers, int $cell, string $title)
{
    return $test->postJson(TT_BASE."/{$code}/tic-tac-toe/move", ['cell_index' => $cell, 'anime_id' => ttId($title)], $headers);
}

/** Replaces the random grid with rows = genres, cols = eras so every Cell{idx}{a,b} fits exactly one square. */
function ttPinGrid(string $code): void
{
    $room = ttRoom($code);
    $state = $room->state;
    $state['rows'] = array_map(fn ($g) => ['id' => "genre:{$g}", 'type' => 'genre', 'value' => $g, 'label' => $g, 'short_label' => $g], TT_ROWS);
    $state['cols'] = [
        ['id' => 'era:2020s', 'type' => 'era', 'value' => '2020s', 'label' => '2020+', 'short_label' => '2020+'],
        ['id' => 'era:2010s', 'type' => 'era', 'value' => '2010s', 'label' => '2010–2019', 'short_label' => '2010s'],
        ['id' => 'era:pre_2010', 'type' => 'era', 'value' => 'pre_2010', 'label' => 'Pre-2010', 'short_label' => 'Pre-2010'],
    ];
    $room->state = $state;
    $room->save();
}

/** Ranked room, pinned grid, turn 1 started. Seat 1 (A, X) is the longer-waiting player. */
function ttStartedRoom($test): array
{
    [$hA, $A] = ttGuest();
    [$hB, $B] = ttGuest();
    $test->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'tic_tac_toe'], $hA)->assertOk()->assertJsonPath('data.status', 'searching');
    $res = $test->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'tic_tac_toe'], $hB)->assertOk()->assertJsonPath('data.status', 'matched');
    $code = $res->json('data.room.code');
    ttPinGrid($code);
    ttAdvance(3);
    ttTick($test, $code, $hA)->assertOk()->assertJsonPath('data.phase', 'turn_active');

    return [$code, $hA, $A, $hB, $B];
}

test('generated board is solvable: every cell and the union have enough matching anime', function () {
    $grid = app(AnimeTicTacToeBoardGenerator::class)->generate();
    $gen = app(AnimeTicTacToeBoardGenerator::class);
    expect($grid['rows'])->toHaveCount(3)->and($grid['cols'])->toHaveCount(3);
    expect(collect([...$grid['rows'], ...$grid['cols']])->pluck('id')->unique())->toHaveCount(6);
    expect($grid['rows'][0])->toHaveKeys(['id', 'type', 'value', 'label', 'short_label']);

    $union = [];
    foreach ($grid['rows'] as $row) {
        foreach ($grid['cols'] as $col) {
            $ids = Anime::all()->filter(fn ($a) => $gen->matchesCriterion($a, $row) && $gen->matchesCriterion($a, $col))->pluck('id')->all();
            expect(count($ids))->toBeGreaterThanOrEqual(2);
            $union = array_unique([...$union, ...$ids]);
        }
    }
    expect(count($union))->toBeGreaterThanOrEqual(9);
});

test('board generation 503s when the catalog cannot form a grid', function () {
    Anime::query()->delete();
    Anime::factory()->count(3)->create();

    expect(fn () => app(AnimeTicTacToeBoardGenerator::class)->generate())->toThrow(HttpException::class);
});

test('countdown tick starts turn 1, valid claims alternate, three in a row settles ranked Elo once', function () {
    [$code, $hA, $A, $hB, $B] = ttStartedRoom($this);
    $state = ttRoom($code)->state;
    expect($state['marks'])->toBe([$A->id => 'X', $B->id => 'O'])->and($state['active_progression_id'])->toBe($A->id);
    Event::assertDispatched(TicTacToeTurnStarted::class, fn ($e) => $e->broadcastAs() === 'ttt.turn_started'
        && $e->broadcastOn()->name === "private-room.{$code}" && $e->payload['turn_number'] === 1 && count($e->payload['rows']) === 3);

    $res = ttMove($this, $code, $hA, 0, 'Cell0a')->assertOk()->assertJsonPath('data.accepted', true);
    expect($res->json('data.state.board.0.mark'))->toBe('X')->and($res->json('data.state.active_progression_id'))->toBe($B->id);
    ttMove($this, $code, $hB, 3, 'Cell3a')->assertOk()->assertJsonPath('data.accepted', true);
    ttMove($this, $code, $hA, 1, 'Cell1a')->assertOk();
    ttMove($this, $code, $hB, 4, 'Cell4a')->assertOk();
    Event::assertDispatchedTimes(TicTacToeCellClaimed::class, 4);
    Event::assertNotDispatched(TicTacToeFinished::class);

    $res = ttMove($this, $code, $hA, 2, 'Cell2a')->assertOk()->assertJsonPath('data.state.phase', 'finished');
    expect($res->json('data.state.winning_line'))->toBe([0, 1, 2])
        ->and($res->json('data.state.settlement.reason'))->toBe('three_in_a_row')
        ->and($res->json('data.state.settlement.winner_progression_id'))->toBe($A->id)
        ->and($res->json('data.state.settlement.players.'.$A->id.'.cells_claimed'))->toBe(3)
        ->and($res->json('data.state.settlement.players.'.$A->id.'.elo_delta'))->toBeGreaterThan(0)
        ->and($res->json('data.state.settlement.players.'.$B->id.'.elo_delta'))->toBeLessThan(0);
    Event::assertDispatchedTimes(TicTacToeFinished::class, 1);
    Event::assertDispatched(TicTacToeFinished::class, fn ($e) => $e->broadcastAs() === 'ttt.finished' && $e->payload['winning_line'] === [0, 1, 2]);

    ttAdvance(60);
    ttTick($this, $code, $hA)->assertOk()->assertJsonPath('data.phase', 'finished');
    ttTick($this, $code, $hB)->assertOk();
    Event::assertDispatchedTimes(TicTacToeFinished::class, 1);
    expect(MatchRecord::count())->toBe(1)->and(MatchRecord::sole()->game_type)->toBe('tic_tac_toe');
    expect($A->refresh()->elo_rating)->toBeGreaterThan(1000)->and($B->refresh()->elo_rating)->toBeLessThan(1000);
});

test('wrong criteria burns the turn, soft errors do not, out-of-turn is 409', function () {
    [$code, $hA, $A, $hB, $B] = ttStartedRoom($this);

    // Wrong guess: valid unused anime that does not fit cell 0.
    $res = ttMove($this, $code, $hA, 0, 'Wrongfit')->assertOk()->assertJsonPath('data.accepted', false);
    expect($res->json('data.state.board.0'))->toBeNull()
        ->and($res->json('data.state.active_progression_id'))->toBe($B->id)
        ->and($res->json('data.state.last_action.type'))->toBe('wrong_guess')
        ->and($res->json('data.state.turn_number'))->toBe(2);
    Event::assertDispatched(TicTacToeTurnMissed::class, fn ($e) => $e->broadcastAs() === 'ttt.turn_missed'
        && $e->payload['reason'] === 'wrong_guess' && $e->payload['missed_progression_id'] === $A->id
        && $e->payload['cell_index'] === 0 && $e->payload['attempted_title'] === 'Wrongfit');
    // The wrong anime was not consumed.
    expect(ttRoom($code)->state['used_anime_ids'])->toBe([]);

    ttMove($this, $code, $hB, 0, 'Cell0a')->assertOk()->assertJsonPath('data.accepted', true);

    // Back on A: soft errors keep the turn.
    ttMove($this, $code, $hA, 0, 'Cell0b')->assertStatus(422)->assertJsonPath('error_code', 'CELL_OCCUPIED');
    ttMove($this, $code, $hA, 1, 'Cell0a')->assertStatus(422)->assertJsonPath('error_code', 'ALREADY_USED');
    $this->postJson(TT_BASE."/{$code}/tic-tac-toe/move", ['cell_index' => 1, 'title' => 'No Such Anime Zzz'], $hA)
        ->assertStatus(422)->assertJsonPath('error_code', 'NOT_FOUND');
    expect(ttRoom($code)->state['active_progression_id'])->toBe($A->id);

    // Out of turn.
    ttMove($this, $code, $hB, 1, 'Cell1a')->assertStatus(409);
    $this->postJson(TT_BASE."/{$code}/tic-tac-toe/move", ['cell_index' => 9, 'anime_id' => ttId('Cell1a')], $hA)->assertStatus(422);
    ttMove($this, $code, $hA, 1, 'Cell1a')->assertOk()->assertJsonPath('data.accepted', true);
});

test('a late move is not accepted and resolves as a timeout', function () {
    [$code, $hA, $A, $hB, $B] = ttStartedRoom($this);
    ttAdvance(26);

    ttMove($this, $code, $hA, 0, 'Cell0a')->assertOk()->assertJsonPath('data.accepted', false)
        ->assertJsonPath('data.state.board.0', null)->assertJsonPath('data.state.active_progression_id', $B->id)
        ->assertJsonPath('data.state.last_action.type', 'timeout');
    Event::assertDispatched(TicTacToeTurnMissed::class, fn ($e) => $e->payload['reason'] === 'timeout');
});

test('a full board with 5 X vs 4 O and no line is a draw', function () {
    [$code, $hA, $A, $hB, $B] = ttStartedRoom($this);
    // X O X / X O O / O X X
    $sequence = [[$hA, 0], [$hB, 1], [$hA, 2], [$hB, 4], [$hA, 3], [$hB, 5], [$hA, 7], [$hB, 6], [$hA, 8]];
    foreach ($sequence as [$h, $cell]) {
        $res = ttMove($this, $code, $h, $cell, "Cell{$cell}a")->assertOk();
    }
    expect($res->json('data.state.phase'))->toBe('finished')
        ->and($res->json('data.state.settlement.is_draw'))->toBeTrue()
        ->and($res->json('data.state.settlement.winner_progression_id'))->toBeNull()
        ->and($res->json('data.state.settlement.reason'))->toBe('board_full')
        ->and($res->json('data.state.settlement.players.'.$A->id.'.cells_claimed'))->toBe(5)
        ->and($res->json('data.state.settlement.players.'.$B->id.'.cells_claimed'))->toBe(4);
    Event::assertDispatchedTimes(TicTacToeFinished::class, 1);
    expect(MatchRecord::sole()->status)->toBe('draw');
});

test('timeouts switch turns and the third consecutive timeout settles as afk_timeout', function () {
    [$code, $hA, $A, $hB, $B] = ttStartedRoom($this);

    ttAdvance(25);
    $res = ttTick($this, $code, $hB)->assertOk();
    expect($res->json('data.active_progression_id'))->toBe($B->id)->and($res->json('data.consecutive_timeouts.'.$A->id))->toBe(1);
    // A duplicate tick before the new deadline changes nothing.
    ttTick($this, $code, $hA)->assertOk()->assertJsonPath('data.turn_number', 2);
    Event::assertDispatchedTimes(TicTacToeTurnMissed::class, 1);
    Event::assertDispatched(TicTacToeTurnMissed::class, fn ($e) => $e->payload['reason'] === 'timeout' && $e->payload['missed_progression_id'] === $A->id
        && $e->payload['cell_index'] === null);

    ttAdvance(25);
    ttTick($this, $code, $hA)->assertOk()->assertJsonPath('data.active_progression_id', $A->id);
    ttAdvance(25);
    ttTick($this, $code, $hA)->assertOk()->assertJsonPath('data.consecutive_timeouts.'.$A->id, 2);
    ttAdvance(25);
    ttTick($this, $code, $hA)->assertOk()->assertJsonPath('data.phase', 'turn_active');
    Event::assertNotDispatched(TicTacToeFinished::class);

    ttAdvance(25);
    $res = ttTick($this, $code, $hA)->assertOk()->assertJsonPath('data.phase', 'finished');
    expect($res->json('data.settlement.reason'))->toBe('afk_timeout')
        ->and($res->json('data.settlement.winner_progression_id'))->toBe($B->id);
    Event::assertDispatchedTimes(TicTacToeFinished::class, 1);
    expect(MatchRecord::count())->toBe(1);
});

test('an active move resets the consecutive timeout counter', function () {
    [$code, $hA, $A, $hB, $B] = ttStartedRoom($this);
    ttAdvance(25);
    ttTick($this, $code, $hA)->assertOk()->assertJsonPath('data.consecutive_timeouts.'.$A->id, 1);
    ttMove($this, $code, $hB, 0, 'Cell0a')->assertOk();
    ttMove($this, $code, $hA, 1, 'Cell1a')->assertOk()->assertJsonPath('data.state.consecutive_timeouts.'.$A->id, 0);
});

test('forfeit in an unranked private room awards the opponent and records zero Elo', function () {
    [$hA, $A] = ttGuest(1200);
    [$hB, $B] = ttGuest(900);
    $code = $this->postJson(TT_BASE, ['game_type' => 'tic_tac_toe', 'mode' => 'pvp_1v1'], $hA)->assertCreated()->json('data.code');
    $this->postJson(TT_BASE."/{$code}/join", [], $hB)->assertOk();
    $this->postJson(TT_BASE."/{$code}/ready", ['is_ready' => true], $hB)->assertOk();
    $this->postJson(TT_BASE."/{$code}/start", [], $hA)->assertOk();
    expect(ttRoom($code)->state['phase'])->toBe('countdown');
    ttAdvance(3);
    ttTick($this, $code, $hA)->assertOk()->assertJsonPath('data.phase', 'turn_active');

    $res = $this->postJson(TT_BASE."/{$code}/tic-tac-toe/forfeit", [], $hB)->assertOk()
        ->assertJsonPath('data.settlement.winner_progression_id', $A->id)->assertJsonPath('data.settlement.reason', 'forfeit');
    expect($res->json('data.settlement.players.'.$A->id.'.elo_delta'))->toBe(0)
        ->and($res->json('data.settlement.players.'.$A->id.'.xp_earned'))->toBeGreaterThan(0);
    expect($A->refresh()->elo_rating)->toBe(1200)->and($B->refresh()->elo_rating)->toBe(900);
    $record = MatchRecord::sole();
    expect($record->is_ranked)->toBeFalse()->and($record->game_type)->toBe('tic_tac_toe')->and($record->mode)->toBe('pvp_1v1')
        ->and($record->participants->pluck('elo_delta')->all())->toBe([0, 0]);
    Event::assertDispatchedTimes(TicTacToeFinished::class, 1);
});

test('state, suggest and access rules', function () {
    [$code, $hA, $A, $hB, $B] = ttStartedRoom($this);
    $res = $this->getJson(TT_BASE."/{$code}/tic-tac-toe/state", $hA)->assertOk();
    expect($res->json('data'))->toHaveKeys(['room', 'phase', 'turn_number', 'turn_duration_seconds', 'active_progression_id', 'marks', 'rows', 'cols',
        'board', 'used_anime_ids', 'winning_line', 'scores', 'consecutive_timeouts', 'last_action', 'phase_started_at', 'phase_ends_at', 'server_now', 'settlement'])
        ->and($res->json('data.board'))->toHaveCount(9)->and($res->json('data.turn_duration_seconds'))->toBe(25);

    $this->getJson(TT_BASE."/{$code}/tic-tac-toe/suggest?q=Cell", $hA)->assertOk()->assertJsonCount(6, 'data')
        ->assertJsonStructure(['data' => [['anime_id', 'title', 'poster_url']]]);
    $this->getJson(TT_BASE."/{$code}/tic-tac-toe/suggest?q=C", $hA)->assertOk()->assertJsonCount(0, 'data');

    [$hC] = ttGuest();
    $this->getJson(TT_BASE."/{$code}/tic-tac-toe/state", $hC)->assertStatus(403);
});
