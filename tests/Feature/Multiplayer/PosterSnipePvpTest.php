<?php

use App\Events\Multiplayer\MatchFound;
use App\Events\Multiplayer\PosterSnipe\MatchFinished;
use App\Events\Multiplayer\PosterSnipe\MatchPlayerAnswered;
use App\Events\Multiplayer\PosterSnipe\MatchRoundRevealed;
use App\Events\Multiplayer\PosterSnipe\MatchRoundStarted;
use App\Events\Multiplayer\RoomStateChanged;
use App\Events\Multiplayer\RoomUpdated;
use App\Models\Anime;
use App\Models\GameRoom;
use App\Models\MatchRecord;
use App\Models\PlayerProgression;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const PS_BASE = '/api/v1/multiplayer/rooms';

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-26 12:00:00', 'UTC'));
    Anime::factory()->count(14)->create();
    Event::fake([
        MatchRoundStarted::class, MatchPlayerAnswered::class, MatchRoundRevealed::class, MatchFinished::class,
        MatchFound::class, RoomUpdated::class, RoomStateChanged::class,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

function psGuest(int $elo = 1000): array
{
    $uuid = (string) Str::uuid();

    return [['X-Guest-UUID' => $uuid], PlayerProgression::create(['guest_uuid' => $uuid, 'elo_rating' => $elo])];
}

function psAdvance(int $seconds): void
{
    Carbon::setTestNow(Carbon::now()->addSeconds($seconds));
}

/** Ranked pair via matchmaking; returns [code, hA, A, hB, B]. */
function psRankedRoom($test): array
{
    [$hA, $A] = psGuest();
    [$hB, $B] = psGuest();
    $test->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'poster_snipe_1v1'], $hA)->assertOk()->assertJsonPath('data.status', 'searching');
    $res = $test->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'poster_snipe_1v1'], $hB)->assertOk()->assertJsonPath('data.status', 'matched');

    return [$res->json('data.room.code'), $hA, $A, $hB, $B];
}

function psRoom(string $code): GameRoom
{
    return GameRoom::where('code', $code)->firstOrFail();
}

function psCorrect(string $code, int $round): int
{
    return psRoom($code)->state['rounds'][$round]['correct_option_id'];
}

function psWrong(string $code, int $round): int
{
    $r = psRoom($code)->state['rounds'][$round];

    return collect($r['options'])->firstWhere(fn ($o) => $o['id'] !== $r['correct_option_id'])['id'];
}

function psTick($test, string $code, array $headers)
{
    return $test->postJson(PS_BASE."/{$code}/poster-snipe/tick", [], $headers);
}

function psAnswer($test, string $code, array $headers, int $round, int $option)
{
    return $test->postJson(PS_BASE."/{$code}/poster-snipe/answer", ['round_index' => $round, 'option_id' => $option], $headers);
}

/** Plays every round: A always right after 1s; B right after 4s (or always wrong). Ends after the final settle tick. */
function psPlayOut($test, string $code, array $hA, array $hB, bool $bCorrect): void
{
    psAdvance(3);
    psTick($test, $code, $hA)->assertOk()->assertJsonPath('data.phase', 'round_active');
    $total = psRoom($code)->state['total_rounds'];
    for ($i = 0; $i < $total; $i++) {
        psAdvance(1);
        psAnswer($test, $code, $hA, $i, psCorrect($code, $i))->assertOk();
        psAdvance(3);
        psAnswer($test, $code, $hB, $i, $bCorrect ? psCorrect($code, $i) : psWrong($code, $i))->assertOk()->assertJsonPath('data.phase', 'round_reveal');
        psAdvance(3);
        psTick($test, $code, $hA)->assertOk();
    }
}

test('active round never leaks the answer and hides the opponent pick', function () {
    [$code, $hA, $A, $hB, $B] = psRankedRoom($this);

    expect(psRoom($code)->state['phase'])->toBe('countdown')
        ->and(psRoom($code)->state['rounds'])->toHaveCount(7);
    $this->getJson(PS_BASE."/{$code}/poster-snipe/state", $hA)->assertOk()
        ->assertJsonPath('data.phase', 'countdown')->assertJsonPath('data.active_round', null);

    psAdvance(3);
    $res = psTick($this, $code, $hA)->assertOk()->assertJsonPath('data.phase', 'round_active')
        ->assertJsonMissingPath('data.active_round.correct_option_id')
        ->assertJsonCount(4, 'data.active_round.options');
    expect($res->json('data.active_round.crop_focus.x'))->toBeBetween(0.25, 0.75);
    expect(psRoom($code)->status)->toBe('in_progress');
    Event::assertDispatched(MatchRoundStarted::class, fn ($e) => $e->broadcastAs() === 'match.round_started'
        && ! array_key_exists('correct_option_id', $e->broadcastWith()['round'])
        && $e->broadcastOn()->name === "private-room.{$code}");

    $pick = psCorrect($code, 0);
    psAdvance(1);
    psAnswer($this, $code, $hA, 0, $pick)->assertOk()->assertJsonPath("data.active_round.answers.{$A->id}.option_id", $pick);

    $state = $this->getJson(PS_BASE."/{$code}/poster-snipe/state", $hB)->assertOk()
        ->assertJsonMissingPath('data.active_round.correct_option_id')
        ->assertJsonPath("data.active_round.answers.{$A->id}.locked", true)
        ->assertJsonMissingPath("data.active_round.answers.{$A->id}.option_id")
        ->assertJsonMissingPath("data.active_round.answers.{$A->id}.is_correct");
    expect($state->json('data.scores.'.$A->id))->toBe(0);

    Event::assertDispatched(MatchPlayerAnswered::class, fn ($e) => $e->broadcastAs() === 'match.player_answered'
        && $e->broadcastWith() === ['room_code' => $code, 'current_round' => 0, 'progression_id' => $A->id, 'answered_count' => 1]);

    // Anti-cheat: non-participants, wrong round, and bad options are rejected.
    [$hX] = psGuest();
    $this->getJson(PS_BASE."/{$code}/poster-snipe/state", $hX)->assertForbidden();
    psAnswer($this, $code, $hB, 3, $pick)->assertStatus(409);
    psAnswer($this, $code, $hB, 0, 999999)->assertStatus(422);
});

test('answering twice is idempotent and never double-scores', function () {
    [$code, $hA, $A, $hB] = psRankedRoom($this);
    psAdvance(3);
    psTick($this, $code, $hA);
    psAdvance(2);
    psAnswer($this, $code, $hA, 0, psCorrect($code, 0))->assertOk();
    psAnswer($this, $code, $hA, 0, psWrong($code, 0))->assertOk();
    $answer = psRoom($code)->state['rounds'][0]['answers'][$A->id];
    expect($answer['is_correct'])->toBeTrue();
    Event::assertDispatchedTimes(MatchPlayerAnswered::class, 1);
});

test('ranked 1v1: full match with speed scoring, Elo settlement and no double settle', function () {
    [$code, $hA, $A, $hB, $B] = psRankedRoom($this);

    psAdvance(3);
    psTick($this, $code, $hA)->assertOk();
    psAdvance(1);
    psAnswer($this, $code, $hA, 0, psCorrect($code, 0))->assertOk();
    psAdvance(3);
    $res = psAnswer($this, $code, $hB, 0, psCorrect($code, 0))->assertOk()->assertJsonPath('data.phase', 'round_reveal');
    // 1000ms -> 500 + round(500 * (1 - 1000/15000)) = 967; 4000ms -> 500 + 367 = 867.
    expect($res->json('data.scores.'.$A->id))->toBe(967)
        ->and($res->json('data.scores.'.$B->id))->toBe(867)
        ->and($res->json('data.last_reveal.correct_option_id'))->toBe(psCorrect($code, 0))
        ->and($res->json('data.streaks.'.$A->id))->toBe(1);
    Event::assertDispatched(MatchRoundRevealed::class, fn ($e) => $e->broadcastAs() === 'match.round_revealed'
        && $e->broadcastWith()['is_final_round'] === false
        && $e->broadcastWith()['correct_option_id'] === psCorrect($code, 0));

    // Finish the remaining 6 rounds.
    psAdvance(3);
    psTick($this, $code, $hA)->assertOk();
    for ($i = 1; $i < 7; $i++) {
        psAdvance(1);
        psAnswer($this, $code, $hA, $i, psCorrect($code, $i))->assertOk();
        psAdvance(3);
        psAnswer($this, $code, $hB, $i, psCorrect($code, $i))->assertOk();
        psAdvance(3);
        $last = psTick($this, $code, $hA)->assertOk();
    }
    $last->assertJsonPath('data.phase', 'finished')->assertJsonPath('data.settlement.reason', 'completed')
        ->assertJsonPath('data.settlement.winner_progression_id', $A->id);
    expect($last->json('data.settlement.players.'.$A->id.'.elo_delta'))->toBeGreaterThan(0)
        ->and($last->json('data.settlement.players.'.$B->id.'.elo_delta'))->toBeLessThan(0);

    $A->refresh();
    $B->refresh();
    expect($A->elo_rating)->toBeGreaterThan(1000)->and($B->elo_rating)->toBeLessThan(1000)
        ->and($A->peak_elo)->toBe($A->elo_rating)->and($A->ranked_wins)->toBe(1);
    $record = MatchRecord::sole();
    expect($record->is_ranked)->toBeTrue()->and($record->game_type)->toBe('poster_snipe_1v1')
        ->and($record->idempotency_key)->toBe('room:'.psRoom($code)->id.':poster_snipe_1v1')
        ->and($record->participants)->toHaveCount(2);
    $final = psRoom($code);
    expect($final->status)->toBe('finished')
        ->and($final->players->pluck('score', 'player_progression_id')->all())
        ->toBe([$A->id => $final->state['scores'][$A->id], $B->id => $final->state['scores'][$B->id]]);
    Event::assertDispatchedTimes(MatchFinished::class, 1);
    Event::assertDispatched(MatchFinished::class, fn ($e) => $e->broadcastAs() === 'match.finished' && $e->broadcastWith()['phase'] === 'finished');

    // Duplicate ticks / late forfeits do nothing.
    $elo = $A->elo_rating;
    psAdvance(60);
    psTick($this, $code, $hA)->assertOk()->assertJsonPath('data.phase', 'finished');
    psTick($this, $code, $hB)->assertOk();
    $this->postJson(PS_BASE."/{$code}/poster-snipe/forfeit", [], $hB)->assertOk()->assertJsonPath('data.settlement.winner_progression_id', $A->id);
    expect(MatchRecord::count())->toBe(1)->and($A->refresh()->elo_rating)->toBe($elo);
    Event::assertDispatchedTimes(MatchFinished::class, 1);
});

test('round timeout scores the silent player as zero', function () {
    [$code, $hA, $A, $hB, $B] = psRankedRoom($this);
    psAdvance(3);
    psTick($this, $code, $hA);
    psAdvance(2);
    psAnswer($this, $code, $hA, 0, psCorrect($code, 0))->assertOk();

    psTick($this, $code, $hB)->assertOk()->assertJsonPath('data.phase', 'round_active'); // not due yet: no-op
    Event::assertNotDispatched(MatchRoundRevealed::class);

    psAdvance(15);
    $res = psTick($this, $code, $hB)->assertOk()->assertJsonPath('data.phase', 'round_reveal');
    expect($res->json('data.last_reveal.answers.'.$B->id))->toMatchArray(['option_id' => null, 'is_correct' => false, 'points_earned' => 0])
        ->and($res->json('data.scores.'.$B->id))->toBe(0)
        ->and($res->json('data.scores.'.$A->id))->toBeGreaterThan(500)
        ->and($res->json('data.streaks.'.$B->id))->toBe(0);
    Event::assertDispatchedTimes(MatchRoundRevealed::class, 1);

    // A late answer to the expired round is rejected as stale.
    psAnswer($this, $code, $hB, 0, psCorrect($code, 0))->assertStatus(409);
});

test('forfeit awards the win to the opponent and finishes the match', function () {
    [$code, $hA, $A, $hB, $B] = psRankedRoom($this);
    psAdvance(3);
    psTick($this, $code, $hA);

    $res = $this->postJson(PS_BASE."/{$code}/poster-snipe/forfeit", [], $hB)->assertOk()
        ->assertJsonPath('data.phase', 'finished')->assertJsonPath('data.settlement.reason', 'forfeit')
        ->assertJsonPath('data.settlement.winner_progression_id', $A->id)->assertJsonPath('data.settlement.is_draw', false);
    expect($res->json('data.settlement.players.'.$A->id.'.result'))->toBe('win')
        ->and($res->json('data.settlement.players.'.$B->id.'.result'))->toBe('loss');
    expect($A->refresh()->elo_rating)->toBeGreaterThan(1000)->and($B->refresh()->elo_rating)->toBeLessThan(1000);
    Event::assertDispatchedTimes(MatchFinished::class, 1);
});

test('unranked private room pays casual XP and coins but never touches Elo', function () {
    [$hA, $A] = psGuest(1200);
    [$hB, $B] = psGuest(900);

    $code = $this->postJson(PS_BASE, ['game_type' => 'poster_snipe_1v1', 'mode' => 'pvp_1v1', 'settings' => ['rounds' => 5]], $hA)
        ->assertCreated()->json('data.code');
    expect(psRoom($code)->state)->toBeNull();
    $this->postJson(PS_BASE."/{$code}/join", [], $hB)->assertOk();
    $this->postJson(PS_BASE."/{$code}/ready", ['is_ready' => true], $hB)->assertOk();
    $this->postJson(PS_BASE."/{$code}/start", [], $hA)->assertOk()->assertJsonPath('data.status', 'countdown');
    expect(psRoom($code)->state['total_rounds'])->toBe(5)->and(psRoom($code)->is_ranked)->toBeFalse();

    psPlayOut($this, $code, $hA, $hB, bCorrect: false);

    $res = $this->getJson(PS_BASE."/{$code}/poster-snipe/state", $hB)->assertOk()->assertJsonPath('data.phase', 'finished');
    expect($res->json('data.settlement.winner_progression_id'))->toBe($A->id)
        ->and($res->json('data.settlement.players.'.$A->id.'.elo_delta'))->toBe(0)
        ->and($res->json('data.settlement.players.'.$A->id.'.xp_earned'))->toBeGreaterThan(0)
        ->and($res->json('data.settlement.players.'.$B->id.'.coins_earned'))->toBeGreaterThan(0);

    $A->refresh();
    $B->refresh();
    expect($A->elo_rating)->toBe(1200)->and($B->elo_rating)->toBe(900)
        ->and($A->ranked_matches_played)->toBe(0)
        ->and($A->xp)->toBeGreaterThan(0)->and($B->coins)->toBeGreaterThan(0);
    $record = MatchRecord::sole();
    expect($record->is_ranked)->toBeFalse()->and($record->mode)->toBe('pvp_1v1')
        ->and($record->participants->pluck('elo_delta')->all())->toBe([0, 0]);

    psTick($this, $code, $hA)->assertOk();
    expect(MatchRecord::count())->toBe(1);
});
