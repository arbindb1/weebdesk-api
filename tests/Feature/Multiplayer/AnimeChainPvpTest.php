<?php

use App\Events\Multiplayer\AnimeChain\ChainFinished;
use App\Events\Multiplayer\AnimeChain\ChainLinkAccepted;
use App\Events\Multiplayer\AnimeChain\ChainTurnStarted;
use App\Events\Multiplayer\AnimeChain\ChainTurnTimedOut;
use App\Events\Multiplayer\MatchFound;
use App\Events\Multiplayer\RoomStateChanged;
use App\Events\Multiplayer\RoomUpdated;
use App\Models\Anime;
use App\Models\GameRoom;
use App\Models\MatchRecord;
use App\Models\PlayerProgression;
use App\Services\AnimeChainHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const AC_BASE = '/api/v1/multiplayer/rooms';

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-26 12:00:00', 'UTC'));
    $titles = ['Naruto', 'One Piece', 'Erased', 'Death Note', 'Elfen Lied', 'Bleach', 'Clannad', 'Gintama', 'Haikyuu', 'Monster',
        'Trigun', 'Akira', 'Baccano', 'Fate Zero', 'Hunter x Hunter', 'Initial D', 'Jojo', 'Kaiji', 'Lupin', 'Mushishi'];
    foreach ($titles as $i => $title) {
        Anime::factory()->create(['title' => $title, 'popularity' => $i + 1]);
    }
    Anime::factory()->create(['title' => 'Re:Zero', 'title_english' => 'Re:Zero - Starting Life in Another World', 'aliases' => ['Re:Zero kara Hajimeru Isekai Seikatsu']]);
    Event::fake([
        ChainTurnStarted::class, ChainLinkAccepted::class, ChainTurnTimedOut::class, ChainFinished::class,
        MatchFound::class, RoomUpdated::class, RoomStateChanged::class,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

function acGuest(int $elo = 1000): array
{
    $uuid = (string) Str::uuid();

    return [['X-Guest-UUID' => $uuid], PlayerProgression::create(['guest_uuid' => $uuid, 'elo_rating' => $elo])];
}

function acAdvance(int $seconds): void
{
    Carbon::setTestNow(Carbon::now()->addSeconds($seconds));
}

function acRoom(string $code): GameRoom
{
    return GameRoom::where('code', $code)->firstOrFail();
}

function acAnime(string $title): Anime
{
    return Anime::where('title', $title)->firstOrFail();
}

/** Ranked room in countdown. Seat 1 (A) is the longer-waiting player. */
function acRankedRoom($test): array
{
    [$hA, $A] = acGuest();
    [$hB, $B] = acGuest();
    $test->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'anime_chain'], $hA)->assertOk()->assertJsonPath('data.status', 'searching');
    $res = $test->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'anime_chain'], $hB)->assertOk()->assertJsonPath('data.status', 'matched');

    return [$res->json('data.room.code'), $hA, $A, $hB, $B];
}

/** Rewrites the stored state, e.g. to pin the seed to a known title. */
function acPatch(string $code, callable $fn): void
{
    $room = acRoom($code);
    $room->state = $fn($room->state);
    $room->save();
}

function acSeed(string $code, string $title): void
{
    $anime = acAnime($title);
    $h = app(AnimeChainHelper::class);
    acPatch($code, function (array $s) use ($anime, $title, $h) {
        $s['used_anime_ids'] = [$anime->id];
        $s['required_letter'] = $h->lastAlphaLetter($title);
        $s['chain'] = [['index' => 0, 'anime_id' => $anime->id, 'title' => $title, 'poster_url' => null,
            'start_letter' => $h->firstAlphaLetter($title), 'end_letter' => $h->lastAlphaLetter($title),
            'submitted_by_progression_id' => null, 'points_earned' => 0, 'response_ms' => 0, 'is_seed' => true]];

        return $s;
    });
}

function acTick($test, string $code, array $headers)
{
    return $test->postJson(AC_BASE."/{$code}/anime-chain/tick", [], $headers);
}

function acSubmit($test, string $code, array $headers, array $body)
{
    return $test->postJson(AC_BASE."/{$code}/anime-chain/submit", $body, $headers);
}

/** Ranked room, seed pinned to Naruto (needs 'O'), turn 1 started. */
function acStarted($test, string $seed = 'Naruto'): array
{
    [$code, $hA, $A, $hB, $B] = acRankedRoom($test);
    acSeed($code, $seed);
    acAdvance(3);
    acTick($test, $code, $hA)->assertOk()->assertJsonPath('data.phase', 'turn_active');

    return [$code, $hA, $A, $hB, $B];
}

test('helper extracts first/last letters and compares titles loosely', function () {
    $h = app(AnimeChainHelper::class);
    expect($h->firstAlphaLetter('Steins;Gate 0'))->toBe('S')->and($h->lastAlphaLetter('Steins;Gate 0'))->toBe('E')
        ->and($h->firstAlphaLetter('Re:Zero'))->toBe('R')->and($h->lastAlphaLetter('Re:Zero'))->toBe('O')
        ->and($h->firstAlphaLetter('1234'))->toBeNull()
        ->and($h->key('re zero'))->toBe($h->key('Re:Zero'))
        ->and($h->findByTitle('re zero')?->title)->toBe('Re:Zero')
        ->and($h->findByTitle('Re:Zero kara hajimeru isekai seikatsu')?->title)->toBe('Re:Zero');
});

test('opening seed initialises a full server state in countdown', function () {
    [$code, $hA, $A, $hB, $B] = acRankedRoom($this);
    $s = acRoom($code)->state;

    expect($s['phase'])->toBe('countdown')->and($s['turn_number'])->toBe(0)->and($s['max_turns'])->toBe(30)
        ->and($s['lives'])->toBe([$A->id => 3, $B->id => 3])->and($s['scores'])->toBe([$A->id => 0, $B->id => 0])
        ->and($s['active_progression_id'])->toBe($A->id)
        ->and($s['chain'])->toHaveCount(1)->and($s['chain'][0]['is_seed'])->toBeTrue()
        ->and($s['used_anime_ids'])->toBe([$s['chain'][0]['anime_id']])
        ->and($s['required_letter'])->toBe($s['chain'][0]['end_letter'])
        ->and($s['phase_ends_at'])->toBe('2026-12-26T12:00:03.000Z');
});

test('a catalog under 10 valid titles returns 503 when matchmaking pairs players', function () {
    Anime::query()->where('id', '>', 6)->delete();
    [$hA] = acGuest();
    [$hB] = acGuest();
    $this->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'anime_chain'], $hA)->assertOk();
    $this->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'anime_chain'], $hB)->assertStatus(503);
});

test('valid chain alternates turns, scores the speed, and updates the required letter', function () {
    [$code, $hA, $A, $hB, $B] = acStarted($this);
    Event::assertDispatched(ChainTurnStarted::class, fn ($e) => $e->broadcastAs() === 'chain.turn_started'
        && $e->broadcastOn()->name === "private-room.{$code}" && $e->payload['turn_number'] === 1 && $e->payload['required_letter'] === 'O');
    expect(acRoom($code)->status)->toBe('in_progress');

    acAdvance(3); // 3s of 15 -> speed 80, chain bonus 10 -> 190
    $res = acSubmit($this, $code, $hA, ['title' => 'one piece'])->assertOk()
        ->assertJsonPath('data.turn_number', 2)->assertJsonPath('data.active_progression_id', $B->id)
        ->assertJsonPath('data.required_letter', 'E')->assertJsonPath('data.chain_length', 2);
    expect($res->json('data.scores.'.$A->id))->toBe(190)->and($res->json('data.lives.'.$A->id))->toBe(3);
    Event::assertDispatched(ChainLinkAccepted::class, fn ($e) => $e->broadcastAs() === 'chain.link_accepted'
        && $e->payload['link']['title'] === 'One Piece' && $e->payload['chain_length'] === 2);

    acSubmit($this, $code, $hB, ['anime_id' => acAnime('Erased')->id])->assertOk()
        ->assertJsonPath('data.active_progression_id', $A->id)->assertJsonPath('data.required_letter', 'D');
    expect(acRoom($code)->state['longest_streaks'])->toBe([$A->id => 1, $B->id => 1]);
});

test('soft validation errors cost no life and leave the turn running', function () {
    [$code, $hA, $A, $hB, $B] = acStarted($this);
    acSubmit($this, $code, $hA, ['title' => 'One Piece'])->assertOk();
    acSubmit($this, $code, $hB, ['title' => 'Erased'])->assertOk();
    acSubmit($this, $code, $hA, ['title' => 'Death Note'])->assertOk(); // B now needs 'E'

    acSubmit($this, $code, $hB, ['title' => 'Bleach'])->assertStatus(422)
        ->assertJsonPath('error_code', 'WRONG_LETTER')->assertJsonPath('message', "Must start with 'E'.");
    acSubmit($this, $code, $hB, ['title' => 'Erased'])->assertStatus(422)->assertJsonPath('error_code', 'ALREADY_USED');
    acSubmit($this, $code, $hB, ['title' => 'Zzzz Nothing Like This'])->assertStatus(422)
        ->assertJsonPath('error_code', 'NOT_FOUND')->assertJsonPath('message', 'Anime not found in catalog.');
    acSubmit($this, $code, $hB, ['anime_id' => 999999])->assertStatus(422)->assertJsonPath('error_code', 'NOT_FOUND');
    acSubmit($this, $code, $hA, ['title' => 'Elfen Lied'])->assertStatus(409)->assertJsonPath('message', 'Not your turn');

    $s = acRoom($code)->state;
    expect($s['lives'])->toBe([$A->id => 3, $B->id => 3])->and($s['active_progression_id'])->toBe($B->id)
        ->and($s['turn_number'])->toBe(4)->and($s['chain'])->toHaveCount(4);
    acSubmit($this, $code, $hB, ['title' => 'Elfen Lied'])->assertOk()->assertJsonPath('data.active_progression_id', $A->id);
});

test('suggest searches title, english title and aliases', function () {
    [$code, $hA] = acStarted($this);
    $res = $this->getJson(AC_BASE."/{$code}/anime-chain/suggest?q=er", $hA)->assertOk();
    expect(collect($res->json('data'))->pluck('title')->all())->toContain('Erased')
        ->and($res->json('data.0'))->toHaveKeys(['anime_id', 'title', 'poster_url']);
    $this->getJson(AC_BASE."/{$code}/anime-chain/suggest?q=e", $hA)->assertOk()->assertExactJson(['data' => []]);
    foreach (['starting life', 'hajimeru'] as $q) {
        expect(collect($this->getJson(AC_BASE."/{$code}/anime-chain/suggest?q=".urlencode($q), $hA)->assertOk()->json('data'))->pluck('title')->all())
            ->toBe(['Re:Zero']);
    }
    [$hC] = acGuest();
    $this->getJson(AC_BASE."/{$code}/anime-chain/suggest?q=er", $hC)->assertForbidden();
});

test('timeout costs a life, passes the turn and rotates a dead letter', function () {
    [$code, $hA, $A, $hB, $B] = acStarted($this, 'Bleach');
    acAdvance(16);
    acTick($this, $code, $hB)->assertOk()->assertJsonPath('data.lives.'.$A->id, 2)
        ->assertJsonPath('data.active_progression_id', $B->id)->assertJsonPath('data.turn_number', 2)
        ->assertJsonPath('data.required_letter', 'H');
    Event::assertDispatched(ChainTurnTimedOut::class, fn ($e) => $e->broadcastAs() === 'chain.turn_timed_out'
        && $e->payload['timed_out_progression_id'] === $A->id && $e->payload['new_seed_link'] === null);

    // No anime starts with Q: the next player must not be stranded.
    acPatch($code, function (array $s) {
        $s['required_letter'] = 'Q';
        $s['phase_ends_at'] = '2026-12-26T12:00:00.000Z';

        return $s;
    });
    acTick($this, $code, $hB)->assertOk()->assertJsonPath('data.lives.'.$B->id, 2)->assertJsonPath('data.chain_length', 2);
    $s = acRoom($code)->state;
    expect($s['chain'][1]['is_seed'])->toBeTrue()->and($s['required_letter'])->toBe($s['chain'][1]['end_letter'])
        ->and($s['current_streaks'][$B->id])->toBe(0);
    Event::assertDispatched(ChainTurnTimedOut::class, fn ($e) => $e->payload['new_seed_link'] !== null);
});

test('third lost life settles the ranked match once, with Elo', function () {
    [$code, $hA, $A, $hB, $B] = acStarted($this);
    acPatch($code, function (array $s) use ($A) {
        $s['lives'][$A->id] = 1;
        $s['scores'][$A->id] = 250;

        return $s;
    });
    acAdvance(16);
    $res = acTick($this, $code, $hB)->assertOk()->assertJsonPath('data.phase', 'finished')
        ->assertJsonPath('data.settlement.reason', 'lives_depleted')->assertJsonPath('data.settlement.winner_progression_id', $B->id);
    expect($res->json('data.settlement.players.'.$B->id.'.elo_delta'))->toBeGreaterThan(0)
        ->and($res->json('data.settlement.players.'.$A->id.'.elo_delta'))->toBeLessThan(0)
        ->and($res->json('data.settlement.players.'.$A->id.'.lives_remaining'))->toBe(0);
    Event::assertDispatched(ChainFinished::class, fn ($e) => $e->broadcastAs() === 'chain.finished' && $e->payload['settlement']['reason'] === 'lives_depleted');

    acAdvance(30);
    acTick($this, $code, $hA)->assertOk()->assertJsonPath('data.phase', 'finished');
    acTick($this, $code, $hB)->assertOk();
    Event::assertDispatchedTimes(ChainFinished::class, 1);
    $record = MatchRecord::sole();
    expect($record->is_ranked)->toBeTrue()->and($record->game_type)->toBe('anime_chain')->and($record->idempotency_key)->toBe('room:'.acRoom($code)->id.':anime_chain');
    expect($B->refresh()->elo_rating)->toBeGreaterThan(1000)->and($A->refresh()->elo_rating)->toBeLessThan(1000);
});

test('late submission is not accepted and resolves the timeout instead', function () {
    [$code, $hA, $A, $hB, $B] = acStarted($this, 'Bleach');
    acAdvance(16);
    acSubmit($this, $code, $hA, ['title' => 'Haikyuu'])->assertOk()
        ->assertJsonPath('data.lives.'.$A->id, 2)->assertJsonPath('data.active_progression_id', $B->id)
        ->assertJsonPath('data.chain_length', 1)->assertJsonPath('data.scores.'.$A->id, 0);
    Event::assertDispatched(ChainTurnTimedOut::class);
    Event::assertNotDispatched(ChainLinkAccepted::class);
});

test('max turns settles on lives then score', function () {
    [$code, $hA, $A, $hB, $B] = acStarted($this);
    acPatch($code, function (array $s) use ($A, $B) {
        $s['turn_number'] = 30;
        $s['lives'] = [$A->id => 3, $B->id => 2];

        return $s;
    });
    acSubmit($this, $code, $hA, ['title' => 'One Piece'])->assertOk()->assertJsonPath('data.phase', 'finished')
        ->assertJsonPath('data.settlement.reason', 'max_turns')->assertJsonPath('data.settlement.winner_progression_id', $A->id);
    Event::assertDispatched(ChainFinished::class, fn ($e) => $e->payload['settlement']['reason'] === 'max_turns');
});

test('forfeit gives the win to the opponent', function () {
    [$code, $hA, $A, $hB, $B] = acStarted($this);
    $this->postJson(AC_BASE."/{$code}/anime-chain/forfeit", [], $hA)->assertOk()
        ->assertJsonPath('data.settlement.reason', 'forfeit')->assertJsonPath('data.settlement.winner_progression_id', $B->id);
    $this->postJson(AC_BASE."/{$code}/anime-chain/forfeit", [], $hA)->assertOk();
    Event::assertDispatchedTimes(ChainFinished::class, 1);
    expect(MatchRecord::count())->toBe(1);
});

test('unranked private room records a casual match with zero Elo change', function () {
    [$hA, $A] = acGuest(1200);
    [$hB, $B] = acGuest(900);
    $code = $this->postJson(AC_BASE, ['game_type' => 'anime_chain', 'mode' => 'pvp_1v1'], $hA)->assertCreated()->json('data.code');
    $this->postJson(AC_BASE."/{$code}/join", [], $hB)->assertOk();
    $this->postJson(AC_BASE."/{$code}/ready", ['is_ready' => true], $hB)->assertOk();
    $this->postJson(AC_BASE."/{$code}/start", [], $hA)->assertOk();
    expect(acRoom($code)->state['phase'])->toBe('countdown');
    acAdvance(3);
    acTick($this, $code, $hA)->assertOk()->assertJsonPath('data.phase', 'turn_active');

    $res = $this->postJson(AC_BASE."/{$code}/anime-chain/forfeit", [], $hB)->assertOk()->assertJsonPath('data.settlement.winner_progression_id', $A->id);
    expect($res->json('data.settlement.players.'.$A->id.'.elo_delta'))->toBe(0)
        ->and($res->json('data.settlement.players.'.$A->id.'.xp_earned'))->toBeGreaterThan(0);
    expect($A->refresh()->elo_rating)->toBe(1200)->and($B->refresh()->elo_rating)->toBe(900);
    $record = MatchRecord::sole();
    expect($record->is_ranked)->toBeFalse()->and($record->game_type)->toBe('anime_chain')->and($record->mode)->toBe('pvp_1v1')
        ->and($record->participants->pluck('elo_delta')->all())->toBe([0, 0]);
});

test('state endpoint resolves an expired countdown on load and rejects non-participants', function () {
    [$code, $hA, $A, $hB, $B] = acRankedRoom($this);
    acAdvance(5);
    $res = $this->getJson(AC_BASE."/{$code}/anime-chain/state", $hB)->assertOk()->assertJsonPath('data.phase', 'turn_active')
        ->assertJsonPath('data.turn_number', 1)->assertJsonPath('data.turn_duration_seconds', 15);
    expect($res->json('data'))->toHaveKeys(['room', 'max_turns', 'active_progression_id', 'required_letter', 'phase_started_at', 'phase_ends_at', 'server_now', 'lives', 'scores', 'chain', 'chain_length', 'settlement']);
    [$hC] = acGuest();
    $this->getJson(AC_BASE."/{$code}/anime-chain/state", $hC)->assertForbidden();
    $this->postJson(AC_BASE."/{$code}/anime-chain/submit", [], $hA)->assertStatus(422);
});
