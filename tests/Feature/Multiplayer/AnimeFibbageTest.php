<?php

use App\Events\Multiplayer\AnimeFibbage\FibbageFinished;
use App\Events\Multiplayer\AnimeFibbage\FibbageLieSubmitted;
use App\Events\Multiplayer\AnimeFibbage\FibbagePlayerLeft;
use App\Events\Multiplayer\AnimeFibbage\FibbageRoundRevealed;
use App\Events\Multiplayer\AnimeFibbage\FibbageRoundStarted;
use App\Events\Multiplayer\AnimeFibbage\FibbageVoteSubmitted;
use App\Events\Multiplayer\AnimeFibbage\FibbageVotingStarted;
use App\Events\Multiplayer\MatchFound;
use App\Events\Multiplayer\RoomStateChanged;
use App\Events\Multiplayer\RoomUpdated;
use App\Models\Anime;
use App\Models\GameRoom;
use App\Models\MatchRecord;
use App\Models\PlayerProgression;
use App\Services\AnimeFibbagePromptGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const FB_BASE = '/api/v1/multiplayer/rooms';

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-26 12:00:00', 'UTC'));
    Event::fake([
        FibbageRoundStarted::class, FibbageLieSubmitted::class, FibbageVotingStarted::class, FibbageVoteSubmitted::class,
        FibbageRoundRevealed::class, FibbagePlayerLeft::class, FibbageFinished::class,
        MatchFound::class, RoomUpdated::class, RoomStateChanged::class,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

function fbGuest(): array
{
    $uuid = (string) Str::uuid();

    return [['X-Guest-UUID' => $uuid], PlayerProgression::create(['guest_uuid' => $uuid])];
}

function fbAdvance(int $seconds): void
{
    Carbon::setTestNow(Carbon::now()->addSeconds($seconds));
}

function fbRoom(string $code): GameRoom
{
    return GameRoom::where('code', $code)->firstOrFail();
}

function fbRound(string $code): array
{
    $state = fbRoom($code)->state;

    return $state['rounds'][$state['current_round']];
}

function fbTick($test, string $code, array $h)
{
    return $test->postJson(FB_BASE."/{$code}/fibbage/tick", [], $h);
}

function fbLie($test, string $code, array $h, int $round, string $text)
{
    return $test->postJson(FB_BASE."/{$code}/fibbage/lie", ['round_index' => $round, 'lie_text' => $text], $h);
}

function fbVote($test, string $code, array $h, int $round, string $choiceId)
{
    return $test->postJson(FB_BASE."/{$code}/fibbage/vote", ['round_index' => $round, 'choice_id' => $choiceId], $h);
}

function fbChoiceId(string $code, string $text): string
{
    return collect(fbRound($code)['choices'])->firstWhere('text', $text)['choice_id'];
}

function fbTruthId(string $code): string
{
    return collect(fbRound($code)['choices'])->firstWhere('is_truth', true)['choice_id'];
}

/** Lobby with N players (host first), everyone ready, not started. */
function fbLobby($test, int $count = 3, array $settings = []): array
{
    $players = [];
    for ($i = 0; $i < $count; $i++) {
        $players[] = fbGuest();
    }
    $body = ['game_type' => 'fibbage', 'mode' => 'party'] + ($settings ? ['settings' => $settings] : []);
    $code = $test->postJson(FB_BASE, $body, $players[0][0])->assertCreated()->json('data.code');
    foreach (array_slice($players, 1) as [$h]) {
        $test->postJson(FB_BASE."/{$code}/join", [], $h)->assertOk();
        $test->postJson(FB_BASE."/{$code}/ready", ['is_ready' => true], $h)->assertOk();
    }

    return [$code, $players];
}

/** Started match, past the countdown, in `submitting_lies` round 0. Returns [code, hA, A, hB, B, hC, C]. */
function fbStarted($test, array $settings = ['rounds' => 3]): array
{
    [$code, [[$hA, $A], [$hB, $B], [$hC, $C]]] = fbLobby($test, 3, $settings);
    $test->postJson(FB_BASE."/{$code}/start", [], $hA)->assertOk()->assertJsonPath('data.status', 'countdown');
    fbAdvance(3);
    fbTick($test, $code, $hA)->assertOk()->assertJsonPath('data.phase', 'submitting_lies');

    return [$code, $hA, $A, $hB, $B, $hC, $C];
}

/** All three write a lie, voting opens. */
function fbToVoting($test, string $code, array $hs, int $round = 0): void
{
    foreach ($hs as $i => $h) {
        fbLie($test, $code, $h, $round, 'Lie '.['A', 'B', 'C'][$i].$round)->assertOk();
    }
}

test('party room rules: 3-8 players, unranked, no ranked queue, host needs 3', function () {
    [$hA] = fbGuest();
    $res = $this->postJson(FB_BASE, ['game_type' => 'fibbage', 'mode' => 'party', 'is_ranked' => true], $hA)->assertCreated()
        ->assertJsonPath('data.min_players', 3)->assertJsonPath('data.max_players', 8)->assertJsonPath('data.is_ranked', false);
    expect($res->json('data.game_type'))->toBe('fibbage');

    foreach ([[20, 8], [1, 3], [5, 5]] as [$ask, $got]) {
        [$h] = fbGuest();
        $this->postJson(FB_BASE, ['game_type' => 'fibbage', 'mode' => 'party', 'settings' => ['max_players' => $ask]], $h)
            ->assertCreated()->assertJsonPath('data.max_players', $got);
    }
    $this->postJson(FB_BASE, ['game_type' => 'fibbage', 'mode' => 'pvp_1v1'], $hA)->assertStatus(422);

    // Ranked 1v1 queue rejects it.
    $this->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'fibbage'], $hA)->assertStatus(422);

    // Only 2 players: start refused.
    [$code, [[$h1], [$h2]]] = fbLobby($this, 2);
    $this->postJson(FB_BASE."/{$code}/start", [], $h1)->assertStatus(422);

    // Full room (max 3) rejects a 4th, and 3 ready players start.
    [$code, [[$h1]]] = fbLobby($this, 3, ['max_players' => 3]);
    [$h4] = fbGuest();
    $this->postJson(FB_BASE."/{$code}/join", [], $h4)->assertStatus(409);
    $this->postJson(FB_BASE."/{$code}/start", [], $h1)->assertOk()->assertJsonPath('data.status', 'countdown');
    expect(fbRoom($code)->state['phase'])->toBe('countdown')->and(fbRoom($code)->state['total_rounds'])->toBe(5);

    // 8 players is accepted.
    [$code8, $players8] = fbLobby($this, 8);
    $this->postJson(FB_BASE."/{$code8}/start", [], $players8[0][0])->assertOk();
    expect(fbRoom($code8)->state['active_progression_ids'])->toHaveCount(8);
});

test('prompt bank is curated, accurate in shape and never repeats within a match', function () {
    $bank = AnimeFibbagePromptGenerator::bank();
    expect(count($bank))->toBeGreaterThanOrEqual(35);
    $categories = ['BEHIND THE SCENES', 'WILD LORE', 'MANGA FACT', 'CREATOR TRIVIA', 'PLOT TWIST'];
    foreach ($bank as $p) {
        expect($categories)->toContain($p['category'])
            ->and($p['prompt_text'])->toContain('______')
            ->and($p['fallback_lies'])->toHaveCount(3);
        foreach ($p['fallback_lies'] as $lie) {
            expect(AnimeFibbagePromptGenerator::normalizeAnswer($lie))->not->toBe(AnimeFibbagePromptGenerator::normalizeAnswer($p['truth']));
        }
    }
    expect(collect($bank)->pluck('prompt_id')->unique())->toHaveCount(count($bank));

    $deck = app(AnimeFibbagePromptGenerator::class)->generate(7);
    expect($deck)->toHaveCount(7)->and(collect($deck)->pluck('prompt_id')->unique())->toHaveCount(7);
    expect(app(AnimeFibbagePromptGenerator::class)->generate(99))->toHaveCount(7)
        ->and(app(AnimeFibbagePromptGenerator::class)->generate(0))->toHaveCount(3);

    expect(AnimeFibbagePromptGenerator::normalizeAnswer('  The   Dragon-Ball!! '))->toBe('dragonball')
        ->and(AnimeFibbagePromptGenerator::normalizeAnswer('An  Angel'))->toBe('angel');

    // A short bank is topped up from the Anime table.
    foreach (['A', 'B', 'C', 'D'] as $i => $s) {
        Anime::factory()->create(['title' => "Dyn {$i}", 'studios' => ["Studio {$s}"]]);
    }
    $mixed = app(AnimeFibbagePromptGenerator::class)->generate(3, array_slice($bank, 0, 2));
    expect($mixed)->toHaveCount(3)->and($mixed[2]['prompt_id'])->toStartWith('dyn-studio-')->and($mixed[2]['fallback_lies'])->toHaveCount(3);
});

test('state never leaks the truth or other players\' lies; voting strips authors and truth flags', function () {
    [$code, $hA, $A, $hB, $B, $hC, $C] = fbStarted($this);
    $round = fbRound($code);

    fbLie($this, $code, $hA, 0, 'Secret lie from A')->assertOk()->assertJsonPath('data.my_lie', 'Secret lie from A');
    $b = $this->getJson(FB_BASE."/{$code}/fibbage/state", $hB)->assertOk()->assertJsonPath('data.phase', 'submitting_lies')
        ->assertJsonPath('data.my_lie', null)->assertJsonPath('data.submitted_progression_ids', [$A->id])->json('data');
    $json = json_encode($b);
    expect($json)->not->toContain(json_encode($round['truth']))->not->toContain('Secret lie from A')->not->toContain('fallback')->not->toContain('normalized');
    expect($b['prompt'])->toBe(['index' => 0, 'category' => $round['category'], 'prompt_text' => $round['prompt_text'], 'is_final_round' => false]);

    fbLie($this, $code, $hB, 0, 'Secret lie from B')->assertOk();
    $afterC = fbLie($this, $code, $hC, 0, 'Secret lie from C')->assertOk()->assertJsonPath('data.phase', 'voting')->json('data');
    expect($afterC['my_lie_choice_id'])->not->toBeNull()->and($afterC['choices'])->toHaveCount(4);

    foreach ([[$hA, $A, 'A'], [$hB, $B, 'B'], [$hC, $C, 'C']] as [$h, $p, $letter]) {
        $s = $this->getJson(FB_BASE."/{$code}/fibbage/state", $h)->assertOk()->json('data');
        expect($s['phase'])->toBe('voting')
            ->and(array_keys($s['choices'][0]))->toBe(['choice_id', 'text'])
            ->and($s['my_lie_choice_id'])->toBe(fbChoiceId($code, "Secret lie from {$letter}"))
            ->and($s['my_vote_choice_id'])->toBeNull();
        $j = json_encode($s);
        expect($j)->not->toContain('is_truth')->not->toContain('author_progression_id')->not->toContain('is_auto_filled');
    }

    Event::assertDispatched(FibbageLieSubmitted::class, function ($e) {
        $p = $e->broadcastWith();

        return $e->broadcastAs() === 'fibbage.lie_submitted' && ! str_contains(json_encode($p), 'Secret lie')
            && array_keys($p) === ['room_code', 'current_round', 'progression_id', 'submitted_count', 'expected_count'];
    });
    Event::assertDispatched(FibbageVotingStarted::class, function ($e) {
        $p = $e->broadcastWith();
        $j = json_encode($p);

        return $e->broadcastAs() === 'fibbage.voting_started' && $p['phase'] === 'voting'
            && ! str_contains($j, 'is_truth') && ! str_contains($j, 'author_progression_id') && ! str_contains($j, 'is_auto_filled')
            && array_keys($p['choices'][0]) === ['choice_id', 'text'];
    });
    Event::assertDispatched(FibbageRoundStarted::class, fn ($e) => $e->broadcastAs() === 'fibbage.round_started'
        && ! str_contains(json_encode($e->broadcastWith()), json_encode($round['truth'])) && $e->broadcastWith()['phase'] === 'submitting_lies');

    // Voting broadcast never carries the choice either.
    fbVote($this, $code, $hA, 0, fbTruthId($code))->assertOk()->assertJsonPath('data.my_vote_choice_id', fbTruthId($code));
    Event::assertDispatched(FibbageVoteSubmitted::class, fn ($e) => $e->broadcastAs() === 'fibbage.vote_submitted'
        && ! array_key_exists('choice_id', $e->broadcastWith()) && $e->broadcastWith()['voted_count'] === 1);
});

test('truth collision, duplicate lie, self vote and other guards', function () {
    [$code, $hA, $A, $hB, $B, $hC, $C] = fbStarted($this);
    $truth = fbRound($code)['truth'];

    fbLie($this, $code, $hA, 0, strtoupper("  {$truth}! "))->assertStatus(422)->assertJsonPath('error_code', 'TOO_CLOSE_TO_TRUTH')
        ->assertJsonPath('message', "That's actually the TRUTH! Write a convincing lie instead.");
    fbLie($this, $code, $hA, 0, '   ')->assertStatus(422);
    fbLie($this, $code, $hA, 0, str_repeat('x', 61))->assertStatus(422);

    fbLie($this, $code, $hA, 0, 'Flying Pig')->assertOk();
    fbLie($this, $code, $hA, 0, 'Something else')->assertOk()->assertJsonPath('data.my_lie', 'Flying Pig'); // idempotent
    fbLie($this, $code, $hB, 0, 'the  flying pig!!')->assertStatus(422)->assertJsonPath('error_code', 'DUPLICATE_LIE')
        ->assertJsonPath('message', 'Someone already wrote that lie — try a different one!');
    fbLie($this, $code, $hB, 1, 'Wrong round')->assertStatus(409);
    fbVote($this, $code, $hB, 0, 'c1')->assertStatus(409); // not voting yet
    [$hX] = fbGuest();
    fbLie($this, $code, $hX, 0, 'Outsider')->assertStatus(403);

    fbLie($this, $code, $hB, 0, 'Purple Fox')->assertOk();
    fbLie($this, $code, $hC, 0, 'Cactus')->assertOk()->assertJsonPath('data.phase', 'voting');

    fbVote($this, $code, $hA, 0, fbChoiceId($code, 'Flying Pig'))->assertStatus(422)->assertJsonPath('error_code', 'CANNOT_VOTE_OWN_LIE')
        ->assertJsonPath('message', "You can't vote for your own lie!");
    fbVote($this, $code, $hA, 0, 'nope')->assertStatus(422)->assertJsonPath('error_code', 'INVALID_CHOICE');
    fbLie($this, $code, $hA, 0, 'Late lie')->assertStatus(409);
    fbVote($this, $code, $hA, 0, fbChoiceId($code, 'Purple Fox'))->assertOk();
    fbVote($this, $code, $hA, 0, fbTruthId($code))->assertOk()->assertJsonPath('data.my_vote_choice_id', fbChoiceId($code, 'Purple Fox')); // idempotent
});

test('full match: scoring, 2x final round, settlement, awards and no double settlement', function () {
    [$code, $hA, $A, $hB, $B, $hC, $C] = fbStarted($this);
    $hs = [$hA, $hB, $hC];

    // Round 0: B & C fall for A's lie, A finds the truth.
    fbToVoting($this, $code, $hs, 0);
    fbVote($this, $code, $hB, 0, fbChoiceId($code, 'Lie A0'))->assertOk();
    expect(fbRoom($code)->state['scores'])->toBe([$A->id => 0, $B->id => 0, $C->id => 0]); // never mid-voting
    fbVote($this, $code, $hC, 0, fbChoiceId($code, 'Lie A0'))->assertOk();
    $reveal = fbVote($this, $code, $hA, 0, fbTruthId($code))->assertOk()->assertJsonPath('data.phase', 'round_reveal')->json('data');
    expect($reveal['scores'])->toBe([$A->id => 2000, $B->id => 0, $C->id => 0])
        ->and($reveal['last_reveal']['round_deltas'][$A->id])->toBe(['truth_points' => 1000, 'fool_points' => 1000, 'total_delta' => 2000, 'fooled_count' => 2])
        ->and($reveal['last_reveal']['truth_text'])->toBe(fbRound($code)['truth']);
    Event::assertDispatched(FibbageRoundRevealed::class, function ($e) use ($A, $B, $C) {
        $p = $e->broadcastWith();

        return $e->broadcastAs() === 'fibbage.round_revealed' && $p['is_final_round'] === false
            && collect($p['choices'])->every(fn ($c) => array_key_exists('is_truth', $c) && array_key_exists('author_progression_id', $c) && array_key_exists('voter_progression_ids', $c))
            && collect($p['choices'])->firstWhere('text', 'Lie A0')['voter_progression_ids'] === [$B->id, $C->id]
            && $p['scores'][$A->id] === 2000;
    });

    // Round 1: nobody writes anything — fallback lies fill in, nobody votes.
    fbTick($this, $code, $hA)->assertJsonPath('data.phase', 'round_reveal'); // not due yet
    fbAdvance(8);
    fbTick($this, $code, $hA)->assertJsonPath('data.phase', 'submitting_lies')->assertJsonPath('data.current_round', 1);
    fbAdvance(35);
    fbTick($this, $code, $hB)->assertJsonPath('data.phase', 'voting');
    fbAdvance(20);
    fbTick($this, $code, $hC)->assertJsonPath('data.phase', 'round_reveal');
    expect(fbRoom($code)->state['scores'][$A->id])->toBe(2000);

    // Round 2 (final, 2x): same pattern.
    fbAdvance(8);
    $s = fbTick($this, $code, $hA)->assertJsonPath('data.current_round', 2)->assertJsonPath('data.prompt.is_final_round', true)->json('data');
    expect($s['phase'])->toBe('submitting_lies');
    fbToVoting($this, $code, $hs, 2);
    fbVote($this, $code, $hB, 2, fbChoiceId($code, 'Lie A2'))->assertOk();
    fbVote($this, $code, $hC, 2, fbChoiceId($code, 'Lie A2'))->assertOk();
    $final = fbVote($this, $code, $hA, 2, fbTruthId($code))->assertOk()->json('data');
    expect($final['scores'][$A->id])->toBe(2000 + 4000)
        ->and($final['last_reveal']['round_deltas'][$A->id]['total_delta'])->toBe(4000);

    fbAdvance(8);
    $done = fbTick($this, $code, $hA)->assertJsonPath('data.phase', 'finished')->json('data.settlement');
    expect($done['reason'])->toBe('completed')->and($done['winner_progression_ids'])->toBe([$A->id])->and($done['is_draw'])->toBeFalse()
        ->and($done['standings'][0])->toMatchArray(['rank' => 1, 'progression_id' => $A->id, 'score' => 6000, 'truths_found' => 2, 'players_fooled' => 4, 'times_fooled' => 0])
        ->and($done['standings'])->toHaveCount(3)
        ->and($done['awards']['master_liar'])->toBe(['progression_id' => $A->id, 'count' => 4])
        ->and($done['awards']['truth_seeker'])->toBe(['progression_id' => $A->id, 'count' => 2])
        ->and($done['awards']['most_gullible']['count'])->toBe(2);
    Event::assertDispatched(FibbageFinished::class, fn ($e) => $e->broadcastAs() === 'fibbage.finished' && $e->broadcastWith()['settlement']['match_record_id'] === $done['match_record_id']);

    $record = MatchRecord::findOrFail($done['match_record_id']);
    expect($record->mode)->toBe('party')->and($record->is_ranked)->toBeFalse()->and($record->idempotency_key)->toBe('room:'.fbRoom($code)->id.':fibbage')
        ->and($record->participants)->toHaveCount(3)->and($record->participants->every(fn ($p) => $p->elo_delta === 0))->toBeTrue()
        ->and($record->participants->firstWhere('player_progression_id', $A->id)->result)->toBe('win');
    $xpWinner = $done['standings'][0]['xp_earned'];
    expect($xpWinner)->toBeGreaterThan($done['standings'][1]['xp_earned']);
    expect(fbRoom($code)->status)->toBe('finished');

    // Replays and late actions don't re-settle.
    fbAdvance(60);
    fbTick($this, $code, $hB)->assertOk()->assertJsonPath('data.phase', 'finished');
    $this->postJson(FB_BASE."/{$code}/fibbage/leave", [], $hC)->assertOk();
    expect(MatchRecord::where('game_type', 'fibbage')->count())->toBe(1)
        ->and($A->fresh()->games_played)->toBe(1);
    Event::assertDispatchedTimes(FibbageFinished::class, 1);
});

test('timeout auto-fills fallback lies that earn nothing; strict deadlines advance the phase', function () {
    [$code, $hA, $A, $hB, $B, $hC, $C] = fbStarted($this);

    fbLie($this, $code, $hA, 0, 'Only A wrote')->assertOk();
    fbAdvance(35);
    // A late lie past the deadline is not accepted: the phase moves on instead.
    fbLie($this, $code, $hB, 0, 'Too late')->assertOk()->assertJsonPath('data.phase', 'voting');
    $round = fbRound($code);
    expect($round['lies'])->toHaveCount(3)->and(collect($round['lies'])->where('is_auto_filled', true))->toHaveCount(2)
        ->and(collect($round['choices'])->pluck('text')->all())->not->toContain('Too late');

    $autoText = $round['lies'][$B->id]['text'];
    $autoChoice = collect($round['choices'])->firstWhere('text', $autoText);
    expect($autoChoice['is_auto_filled'])->toBeTrue()->and($autoChoice['author_progression_id'])->toBeNull();

    fbVote($this, $code, $hA, 0, $autoChoice['choice_id'])->assertOk();
    fbVote($this, $code, $hC, 0, fbChoiceId($code, 'Only A wrote'))->assertOk();
    fbAdvance(20);
    // A vote past the deadline resolves the round instead of being recorded.
    fbVote($this, $code, $hB, 0, fbTruthId($code))->assertOk()->assertJsonPath('data.phase', 'round_reveal');
    $state = fbRoom($code)->state;
    expect($state['scores'][$A->id])->toBe(500)->and($state['scores'][$B->id])->toBe(0)->and($state['scores'][$C->id])->toBe(0)
        ->and($state['rounds'][0]['round_deltas'][$B->id]['fool_points'])->toBe(0)
        ->and($state['stats'][$A->id]['times_fooled'])->toBe(0);
});

test('leaving mid-match unblocks the table and settles below two players', function () {
    // Leaves while voting: A & B already voted, so C leaving resolves the round.
    [$code, $hA, $A, $hB, $B, $hC, $C] = fbStarted($this, ['rounds' => 4]);
    fbToVoting($this, $code, [$hA, $hB, $hC], 0);
    fbVote($this, $code, $hA, 0, fbChoiceId($code, 'Lie B0'))->assertOk();
    fbVote($this, $code, $hB, 0, fbTruthId($code))->assertOk()->assertJsonPath('data.phase', 'voting');
    $this->postJson(FB_BASE."/{$code}/fibbage/leave", [], $hC)->assertOk()->assertJsonPath('data.phase', 'round_reveal')
        ->assertJsonPath('data.active_progression_ids', [$A->id, $B->id])->assertJsonPath('data.left_progression_ids', [$C->id]);
    expect(fbRoom($code)->state['scores'][$B->id])->toBe(1500);
    Event::assertDispatched(FibbagePlayerLeft::class, fn ($e) => $e->broadcastAs() === 'fibbage.player_left' && $e->broadcastWith()['progression_id'] === $C->id);
    fbVote($this, $code, $hC, 0, fbTruthId($code))->assertStatus(403);

    // C is gone, so A & B writing their lies is enough to open voting; C leaving again is a no-op.
    fbAdvance(8);
    fbTick($this, $code, $hA)->assertJsonPath('data.phase', 'submitting_lies');
    fbLie($this, $code, $hA, 1, 'Alpha')->assertOk();
    fbLie($this, $code, $hB, 1, 'Beta')->assertOk()->assertJsonPath('data.phase', 'voting');
    $this->postJson(FB_BASE."/{$code}/fibbage/leave", [], $hC)->assertOk()->assertJsonPath('data.phase', 'voting');
    $this->postJson(FB_BASE."/{$code}/fibbage/leave", [], $hB)->assertOk()
        ->assertJsonPath('data.phase', 'finished')->assertJsonPath('data.settlement.reason', 'insufficient_players')
        ->assertJsonPath('data.settlement.winner_progression_ids', [$B->id]);
    Event::assertDispatched(FibbageFinished::class, fn ($e) => $e->broadcastWith()['settlement']['reason'] === 'insufficient_players');
    expect(fbRoom($code)->status)->toBe('finished')->and(MatchRecord::where('game_type', 'fibbage')->first()->participants)->toHaveCount(3);

    // A leave during the lie phase that completes the remaining submissions opens voting.
    [$code2, $hA2, $A2, $hB2, $B2, $hC2, $C2] = fbStarted($this);
    fbLie($this, $code2, $hA2, 0, 'One')->assertOk();
    fbLie($this, $code2, $hB2, 0, 'Two')->assertOk();
    $this->postJson(FB_BASE."/{$code2}/fibbage/leave", [], $hC2)->assertOk()->assertJsonPath('data.phase', 'voting');
    expect(fbRound($code2)['choices'])->toHaveCount(4); // 2 lies + 1 decoy + truth
});
