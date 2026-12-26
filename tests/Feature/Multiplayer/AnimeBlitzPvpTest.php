<?php

use App\Events\Multiplayer\AnimeBlitz\BlitzFinished;
use App\Events\Multiplayer\AnimeBlitz\BlitzPlayerAnswered;
use App\Events\Multiplayer\AnimeBlitz\BlitzRoundRevealed;
use App\Events\Multiplayer\AnimeBlitz\BlitzRoundStarted;
use App\Events\Multiplayer\MatchFound;
use App\Events\Multiplayer\RoomStateChanged;
use App\Events\Multiplayer\RoomUpdated;
use App\Models\Anime;
use App\Models\GameRoom;
use App\Models\MatchRecord;
use App\Models\PlayerProgression;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const AB_BASE = '/api/v1/multiplayer/rooms';

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-26 12:00:00', 'UTC'));
    $studios = ['Madhouse', 'Bones', 'MAPPA', 'Ghibli', 'Trigger', 'Kyoto Animation'];
    foreach (range(1, 24) as $n) {
        Anime::factory()->create([
            'title' => "Series Number {$n}",
            'year' => 2000 + $n,
            'score' => 6 + $n * 0.1,
            'episodes' => 10 + $n,
            'popularity' => $n,
            'studios' => [$studios[$n % 6]],
            'abstract_hint' => "Series Number {$n} follows a band of misfit heroes who travel across a shattered continent number {$n}.",
        ]);
    }
    Event::fake([
        BlitzRoundStarted::class, BlitzPlayerAnswered::class, BlitzRoundRevealed::class, BlitzFinished::class,
        MatchFound::class, RoomUpdated::class, RoomStateChanged::class,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

function abGuest(int $elo = 1000): array
{
    $uuid = (string) Str::uuid();

    return [['X-Guest-UUID' => $uuid], PlayerProgression::create(['guest_uuid' => $uuid, 'elo_rating' => $elo])];
}

function abAdvance(int $seconds): void
{
    Carbon::setTestNow(Carbon::now()->addSeconds($seconds));
}

function abRankedRoom($test): array
{
    [$hA, $A] = abGuest();
    [$hB, $B] = abGuest();
    $test->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'anime_blitz_duel'], $hA)->assertOk()->assertJsonPath('data.status', 'searching');
    $res = $test->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'anime_blitz_duel'], $hB)->assertOk()->assertJsonPath('data.status', 'matched');

    return [$res->json('data.room.code'), $hA, $A, $hB, $B];
}

function abRoom(string $code): GameRoom
{
    return GameRoom::where('code', $code)->firstOrFail();
}

function abCorrect(string $code, int $round): string
{
    return abRoom($code)->state['rounds'][$round]['correct_option_id'];
}

function abWrong(string $code, int $round): string
{
    $r = abRoom($code)->state['rounds'][$round];

    return collect($r['options'])->firstWhere(fn ($o) => $o['id'] !== $r['correct_option_id'])['id'];
}

function abTick($test, string $code, array $headers)
{
    return $test->postJson(AB_BASE."/{$code}/anime-blitz/tick", [], $headers);
}

function abAnswer($test, string $code, array $headers, int $round, string $option)
{
    return $test->postJson(AB_BASE."/{$code}/anime-blitz/answer", ['round_index' => $round, 'option_id' => $option], $headers);
}

/** Plays a round: A right after $aSec, B right (or wrong) after a further $bSec. Lands on round_reveal. */
function abPlayRound($test, string $code, array $hA, array $hB, int $i, int $aSec, int $bSec, bool $aRight = true, bool $bRight = true)
{
    abAdvance($aSec);
    abAnswer($test, $code, $hA, $i, $aRight ? abCorrect($code, $i) : abWrong($code, $i))->assertOk();
    abAdvance($bSec);

    return abAnswer($test, $code, $hB, $i, $bRight ? abCorrect($code, $i) : abWrong($code, $i))->assertOk()
        ->assertJsonPath('data.phase', 'round_reveal');
}

test('questions are built from real anime columns, are distinct, and the final round is 2x', function () {
    [$code] = abRankedRoom($this);
    $rounds = abRoom($code)->state['rounds'];

    expect($rounds)->toHaveCount(10)
        ->and(collect($rounds)->pluck('category')->unique()->count())->toBeGreaterThan(2)
        ->and(collect($rounds)->map(fn ($r) => $r['prompt'].'|'.collect($r['options'])->pluck('label')->sort()->implode(','))->unique()->count())->toBe(10)
        ->and($rounds[9]['is_double_points'])->toBeTrue()->and($rounds[9]['badge_label'])->toBe('FINAL 2X')
        ->and(collect($rounds)->where('is_double_points', true))->toHaveCount(1);
    foreach ($rounds as $r) {
        expect($r['options'])->toHaveCount(4)
            ->and(collect($r['options'])->pluck('label')->unique())->toHaveCount(4)
            ->and(collect($r['options'])->pluck('id')->all())->toContain($r['correct_option_id'])
            ->and($r['category'])->toBeIn(['studio', 'release_year', 'higher_score', 'episode_count', 'synopsis_clue']);
        if ($r['category'] === 'synopsis_clue') {
            expect($r['prompt'])->toContain('____')->not->toMatch('/Series Number \d+ follows/');
        }
        if ($r['category'] === 'higher_score') {
            $label = collect($r['options'])->firstWhere('id', $r['correct_option_id'])['label'];
            $best = Anime::whereIn('title', collect($r['options'])->pluck('label'))->orderByDesc('score')->first()->title;
            expect($label)->toBe($best);
        }
    }
});

test('active round hides the answer, the opponent pick, and delays scoring until resolution', function () {
    [$code, $hA, $A, $hB, $B] = abRankedRoom($this);
    expect(abRoom($code)->state['phase'])->toBe('countdown');

    abAdvance(3);
    $res = abTick($this, $code, $hA)->assertOk()->assertJsonPath('data.phase', 'round_active')
        ->assertJsonMissingPath('data.active_round.correct_option_id')
        ->assertJsonCount(4, 'data.active_round.options');
    expect($res->json('data.active_round'))->toHaveKeys(['index', 'category', 'prompt', 'badge_label', 'image_url', 'is_double_points', 'options']);
    Event::assertDispatched(BlitzRoundStarted::class, fn ($e) => $e->broadcastAs() === 'blitz.round_started'
        && ! array_key_exists('correct_option_id', $e->broadcastWith()['round'])
        && $e->broadcastOn()->name === "private-room.{$code}");

    abAdvance(1);
    $pick = abCorrect($code, 0);
    abAnswer($this, $code, $hA, 0, $pick)->assertOk()
        ->assertJsonPath('data.scores.'.$A->id, 0)->assertJsonPath("data.active_round.answers.{$A->id}.option_id", $pick);

    $state = $this->getJson(AB_BASE."/{$code}/anime-blitz/state", $hB)->assertOk()
        ->assertJsonMissingPath('data.active_round.correct_option_id')
        ->assertJsonPath("data.active_round.answers.{$A->id}.locked", true)
        ->assertJsonMissingPath("data.active_round.answers.{$A->id}.option_id")
        ->assertJsonMissingPath("data.active_round.answers.{$A->id}.is_correct");
    expect($state->json('data.scores.'.$A->id))->toBe(0)->and($state->json('data.streaks.'.$A->id))->toBe(0);
    Event::assertDispatched(BlitzPlayerAnswered::class, fn ($e) => $e->broadcastAs() === 'blitz.player_answered'
        && $e->broadcastWith() === ['room_code' => $code, 'current_round' => 0, 'progression_id' => $A->id, 'answered_count' => 1]);
    Event::assertNotDispatched(BlitzRoundRevealed::class);

    $res = abAnswer($this, $code, $hB, 0, abWrong($code, 0))->assertOk()->assertJsonPath('data.phase', 'round_reveal');
    expect($res->json('data.scores.'.$A->id))->toBeGreaterThan(0)->and($res->json('data.scores.'.$B->id))->toBe(0);

    [$hX] = abGuest();
    $this->getJson(AB_BASE."/{$code}/anime-blitz/state", $hX)->assertForbidden();
});

test('first strike bonus goes to the faster correct player and the final round doubles points', function () {
    [$hA, $A] = abGuest();
    [$hB, $B] = abGuest();
    $code = $this->postJson(AB_BASE, ['game_type' => 'anime_blitz_duel', 'mode' => 'pvp_1v1', 'settings' => ['rounds' => 6]], $hA)->assertCreated()->json('data.code');
    $this->postJson(AB_BASE."/{$code}/join", [], $hB)->assertOk();
    $this->postJson(AB_BASE."/{$code}/ready", ['is_ready' => true], $hB)->assertOk();
    $this->postJson(AB_BASE."/{$code}/start", [], $hA)->assertOk();
    expect(abRoom($code)->state['total_rounds'])->toBe(6);

    abAdvance(3);
    abTick($this, $code, $hA)->assertOk();
    // A at 1000ms: 300 + 350 + 150 first strike = 800. B at 5000ms: 300 + 150 = 450.
    $res = abPlayRound($this, $code, $hA, $hB, 0, 1, 4);
    expect($res->json('data.scores.'.$A->id))->toBe(800)->and($res->json('data.scores.'.$B->id))->toBe(450)
        ->and($res->json('data.last_reveal.first_strike_progression_id'))->toBe($A->id)
        ->and($res->json('data.last_reveal.answers.'.$A->id.'.is_first_strike'))->toBeTrue()
        ->and($res->json('data.last_reveal.answers.'.$B->id.'.is_first_strike'))->toBeFalse();

    // Rounds 1-4: both wrong to reset streaks.
    for ($i = 1; $i <= 4; $i++) {
        abAdvance(3);
        abTick($this, $code, $hA)->assertOk();
        abPlayRound($this, $code, $hA, $hB, $i, 1, 1, aRight: false, bRight: false);
    }
    abAdvance(3);
    abTick($this, $code, $hA)->assertOk()->assertJsonPath('data.active_round.is_double_points', true);
    $before = abRoom($code)->state['scores'];
    $res = abPlayRound($this, $code, $hA, $hB, 5, 1, 3);
    // Final: A (300+350+150)*2 = 1600, B (300+200)*2 = 1000 (streaks were reset, so no streak bonus).
    expect($res->json('data.scores.'.$A->id) - $before[$A->id])->toBe(1600)
        ->and($res->json('data.scores.'.$B->id) - $before[$B->id])->toBe(1000)
        ->and($res->json('data.last_reveal.is_final_round'))->toBeTrue();
});

test('late answers are ignored and the round resolves as a timeout', function () {
    [$code, $hA, $A, $hB, $B] = abRankedRoom($this);
    abAdvance(3);
    abTick($this, $code, $hA);
    abAdvance(2);
    abAnswer($this, $code, $hA, 0, abCorrect($code, 0))->assertOk();

    abAdvance(7); // past the 8s deadline
    $res = abAnswer($this, $code, $hB, 0, abCorrect($code, 0))->assertOk()->assertJsonPath('data.phase', 'round_reveal');
    expect($res->json('data.last_reveal.answers.'.$B->id))->toMatchArray(['option_id' => null, 'is_correct' => false, 'points_earned' => 0])
        ->and($res->json('data.scores.'.$B->id))->toBe(0)
        ->and($res->json('data.streaks.'.$B->id))->toBe(0)
        ->and($res->json('data.scores.'.$A->id))->toBeGreaterThan(300);
    Event::assertDispatchedTimes(BlitzRoundRevealed::class, 1);
});

test('ranked match settles Elo once, writes the match record, and duplicate ticks do not re-settle', function () {
    [$code, $hA, $A, $hB, $B] = abRankedRoom($this);
    abAdvance(3);
    abTick($this, $code, $hA)->assertOk();
    for ($i = 0; $i < 10; $i++) {
        abPlayRound($this, $code, $hA, $hB, $i, 1, 2);
        abAdvance(3);
        $last = abTick($this, $code, $hA)->assertOk();
    }
    $last->assertJsonPath('data.phase', 'finished')->assertJsonPath('data.settlement.reason', 'completed')
        ->assertJsonPath('data.settlement.winner_progression_id', $A->id);
    expect($last->json('data.settlement.players.'.$A->id.'.elo_delta'))->toBeGreaterThan(0)
        ->and($last->json('data.settlement.players.'.$B->id.'.elo_delta'))->toBeLessThan(0);

    $record = MatchRecord::sole();
    expect($record->game_type)->toBe('anime_blitz_duel')->and($record->is_ranked)->toBeTrue()
        ->and($record->idempotency_key)->toBe('room:'.abRoom($code)->id.':anime_blitz_duel')
        ->and($A->refresh()->elo_rating)->toBeGreaterThan(1000)->and($B->refresh()->elo_rating)->toBeLessThan(1000);

    $elo = $A->elo_rating;
    abAdvance(60);
    abTick($this, $code, $hA)->assertOk()->assertJsonPath('data.phase', 'finished');
    abTick($this, $code, $hB)->assertOk();
    expect(MatchRecord::count())->toBe(1)->and($A->refresh()->elo_rating)->toBe($elo);
    Event::assertDispatchedTimes(BlitzFinished::class, 1);
    Event::assertDispatched(BlitzFinished::class, fn ($e) => $e->broadcastAs() === 'blitz.finished' && isset($e->broadcastWith()['server_now']));
});

test('forfeit awards the win to the opponent', function () {
    [$code, $hA, $A, $hB, $B] = abRankedRoom($this);
    abAdvance(3);
    abTick($this, $code, $hA);

    $res = $this->postJson(AB_BASE."/{$code}/anime-blitz/forfeit", [], $hB)->assertOk()
        ->assertJsonPath('data.phase', 'finished')->assertJsonPath('data.settlement.reason', 'forfeit')
        ->assertJsonPath('data.settlement.winner_progression_id', $A->id);
    expect($res->json('data.settlement.players.'.$A->id.'.result'))->toBe('win');
    Event::assertDispatchedTimes(BlitzFinished::class, 1);
});

test('unranked private room pays casual XP and coins with zero Elo change', function () {
    [$hA, $A] = abGuest(1200);
    [$hB, $B] = abGuest(900);
    $code = $this->postJson(AB_BASE, ['game_type' => 'anime_blitz_duel', 'mode' => 'pvp_1v1', 'settings' => ['rounds' => 6]], $hA)->assertCreated()->json('data.code');
    expect(abRoom($code)->state)->toBeNull();
    $this->postJson(AB_BASE."/{$code}/join", [], $hB)->assertOk();
    $this->postJson(AB_BASE."/{$code}/ready", ['is_ready' => true], $hB)->assertOk();
    $this->postJson(AB_BASE."/{$code}/start", [], $hA)->assertOk()->assertJsonPath('data.status', 'countdown');

    abAdvance(3);
    abTick($this, $code, $hA)->assertOk();
    for ($i = 0; $i < 6; $i++) {
        abPlayRound($this, $code, $hA, $hB, $i, 1, 1, aRight: true, bRight: false);
        abAdvance(3);
        abTick($this, $code, $hA)->assertOk();
    }

    $res = $this->getJson(AB_BASE."/{$code}/anime-blitz/state", $hB)->assertOk()->assertJsonPath('data.phase', 'finished');
    expect($res->json('data.settlement.winner_progression_id'))->toBe($A->id)
        ->and($res->json('data.settlement.players.'.$A->id.'.elo_delta'))->toBe(0)
        ->and($res->json('data.settlement.players.'.$A->id.'.xp_earned'))->toBeGreaterThan(0);
    expect($A->refresh()->elo_rating)->toBe(1200)->and($B->refresh()->elo_rating)->toBe(900)->and($B->coins)->toBeGreaterThan(0);
    $record = MatchRecord::sole();
    expect($record->is_ranked)->toBeFalse()->and($record->game_type)->toBe('anime_blitz_duel')->and($record->mode)->toBe('pvp_1v1')
        ->and($record->participants->pluck('elo_delta')->all())->toBe([0, 0]);
});

test('cleanup cancels in-progress rooms idle over 30 minutes and leaves recent matches alone', function () {
    [$oldCode, $hA, $A] = abRankedRoom($this);
    abAdvance(3);
    abTick($this, $oldCode, $hA)->assertOk();
    expect(abRoom($oldCode)->status)->toBe('in_progress');

    Carbon::setTestNow(Carbon::now()->addMinutes(20));
    [$newCode] = abRankedRoom($this);
    Carbon::setTestNow(Carbon::now()->addMinutes(11));

    Artisan::call('multiplayer:cleanup-stale');

    expect(abRoom($oldCode)->status)->toBe('cancelled')->and(abRoom($oldCode)->ended_at)->not->toBeNull()
        ->and(abRoom($newCode)->status)->toBe('countdown')
        ->and(MatchRecord::count())->toBe(0)->and($A->refresh()->elo_rating)->toBe(1000);
});
