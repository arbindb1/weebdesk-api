<?php

use App\Events\Multiplayer\MatchFound;
use App\Events\Multiplayer\RoomStateChanged;
use App\Events\Multiplayer\RoomUpdated;
use App\Events\Multiplayer\TheFloor\FloorCardPassed;
use App\Events\Multiplayer\TheFloor\FloorCardSolved;
use App\Events\Multiplayer\TheFloor\FloorDuelStarted;
use App\Events\Multiplayer\TheFloor\FloorFinished;
use App\Models\Anime;
use App\Models\GameRoom;
use App\Models\MatchRecord;
use App\Models\PlayerProgression;
use App\Services\TheFloorDeckBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

const FL_BASE = '/api/v1/multiplayer/rooms';

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-26 12:00:00', 'UTC'));
    for ($i = 1; $i <= 12; $i++) {
        Anime::factory()->create([
            'title' => "Floor Anime {$i}", 'title_english' => "Floor English {$i}",
            'image_url' => "https://img.test/floor-{$i}.jpg", 'aliases' => ["Floor Romaji {$i}"],
            'genres' => $i <= 6 ? ['Action'] : ['Drama'], 'year' => 2015,
        ]);
    }
    Event::fake([
        FloorDuelStarted::class, FloorCardSolved::class, FloorCardPassed::class, FloorFinished::class,
        MatchFound::class, RoomUpdated::class, RoomStateChanged::class,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

function flGuest(int $elo = 1000): array
{
    $uuid = (string) Str::uuid();

    return [['X-Guest-UUID' => $uuid], PlayerProgression::create(['guest_uuid' => $uuid, 'elo_rating' => $elo])];
}

function flAdvanceMs(int $ms): void
{
    Carbon::setTestNow(Carbon::now()->addMilliseconds($ms));
}

function flRoom(string $code): GameRoom
{
    return GameRoom::where('code', $code)->firstOrFail();
}

/** The server-only current card (tests peek at the DB). */
function flCard(string $code): array
{
    $state = flRoom($code)->state;

    return $state['deck'][$state['card_index']];
}

function flWrongId(string $code): int
{
    return Anime::where('id', '!=', flCard($code)['anime_id'])->value('id');
}

function flGuess($test, string $code, array $h, array $body)
{
    return $test->postJson(FL_BASE."/{$code}/the-floor/guess", $body, $h);
}

function flTick($test, string $code, array $h)
{
    return $test->postJson(FL_BASE."/{$code}/the-floor/tick", [], $h);
}

/** Ranked matchmade room, duel started. A (seat 1) holds the first card. */
function flStarted($test): array
{
    [$hA, $A] = flGuest();
    [$hB, $B] = flGuest();
    $test->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'the_floor'], $hA)->assertOk()->assertJsonPath('data.status', 'searching');
    $code = $test->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'the_floor'], $hB)->assertOk()->assertJsonPath('data.status', 'matched')->json('data.room.code');
    flAdvanceMs(3000);
    flTick($test, $code, $hA)->assertOk()->assertJsonPath('data.phase', 'duel_active');

    return [$code, $hA, $A, $hB, $B];
}

test('catalog under 10 posters returns 503 and a themed category needs 25 anime', function () {
    Anime::query()->limit(3)->delete();
    expect(fn () => app(TheFloorDeckBuilder::class)->build())->toThrow(HttpException::class);

    Anime::query()->delete();
    for ($i = 1; $i <= 30; $i++) {
        Anime::factory()->create(['title' => "Act {$i}", 'image_url' => "https://img.test/a{$i}.jpg", 'genres' => ['Action'], 'year' => 2021]);
    }
    for ($i = 1; $i <= 12; $i++) {
        Anime::factory()->create(['title' => "Oth {$i}", 'image_url' => "https://img.test/o{$i}.jpg", 'genres' => ['Drama'], 'year' => 2005]);
    }
    $built = app(TheFloorDeckBuilder::class)->build();
    expect($built['category']['slug'])->toBeIn(['action', '2020s'])->and(count($built['deck']))->toBe(30);

    Anime::query()->delete();
    for ($i = 1; $i <= 12; $i++) {
        Anime::factory()->create(['title' => "Few {$i}", 'image_url' => "https://img.test/f{$i}.jpg", 'genres' => ['Action'], 'year' => 2005]);
    }
    $built = app(TheFloorDeckBuilder::class)->build();
    expect($built['category']['slug'])->toBe('all')->and(count($built['deck']))->toBe(12);
});

test('active state and broadcasts never leak answers', function () {
    [$code, $hA, $A, $hB, $B] = flStarted($this);
    $card = flCard($code);

    $state = $this->getJson(FL_BASE."/{$code}/the-floor/state", $hB)->assertOk()->assertJsonPath('data.current_card.index', 0)->json('data');
    expect(array_keys($state['current_card']))->toBe(['index', 'image_url']);
    $json = json_encode($state);
    expect($json)->not->toContain('accepted_titles')->not->toContain('anime_id')->not->toContain($card['display_title']);

    Event::assertDispatched(FloorDuelStarted::class, function ($e) use ($card) {
        $p = json_encode($e->broadcastWith());

        return $e->broadcastAs() === 'floor.duel_started' && ! str_contains($p, 'accepted_titles')
            && ! str_contains($p, 'anime_id') && ! str_contains($p, $card['display_title']);
    });

    flGuess($this, $code, $hA, ['anime_id' => $card['anime_id']])->assertOk()->assertJsonPath('data.accepted', true);
    $next = flCard($code);
    Event::assertDispatched(FloorCardSolved::class, function ($e) use ($next, $card) {
        $p = json_encode($e->broadcastWith());

        return $e->broadcastAs() === 'floor.card_solved' && ! str_contains($p, 'accepted_titles') && ! str_contains($p, 'anime_id')
            && ! str_contains($p, $next['display_title']) && str_contains($p, $card['display_title']);
    });
});

test('solve freezes the clock, scores, and hands control to the opponent', function () {
    [$code, $hA, $A, $hB, $B] = flStarted($this);
    $card = flCard($code);
    flAdvanceMs(4500);

    // A normalized alias also counts, and wrong-turn callers are rejected.
    $alias = Str::replace('Anime', 'Romaji', $card['display_title']);
    flGuess($this, $code, $hB, ['anime_id' => $card['anime_id']])->assertStatus(409);
    $res = flGuess($this, $code, $hA, ['title' => strtolower($alias).'!'])->assertOk()
        ->assertJsonPath('data.accepted', true)
        ->assertJsonPath("data.state.clocks_ms.{$A->id}", 40500)
        ->assertJsonPath("data.state.scores.{$A->id}", 1)
        ->assertJsonPath("data.state.clocks_ms.{$B->id}", 45000)
        ->assertJsonPath('data.state.active_progression_id', $B->id)
        ->assertJsonPath('data.state.current_card.index', 1);
    expect($res->json('data.state.phase_ends_at'))->toBe(Carbon::now()->addSeconds(45)->utc()->format('Y-m-d\TH:i:s.v\Z'));
    Event::assertDispatched(FloorCardSolved::class, fn ($e) => $e->payload['solved_by_progression_id'] === $A->id);
});

test('wrong guess neither switches turn nor resets the clock', function () {
    [$code, $hA, $A, $hB, $B] = flStarted($this);
    $before = flRoom($code)->state;
    flAdvanceMs(2000);

    flGuess($this, $code, $hA, ['anime_id' => flWrongId($code)])->assertOk()
        ->assertJsonPath('data.accepted', false)
        ->assertJsonPath('data.state.active_progression_id', $A->id)
        ->assertJsonPath("data.state.clocks_ms.{$A->id}", 45000)
        ->assertJsonPath('data.state.phase_ends_at', $before['phase_ends_at'])
        ->assertJsonPath('data.state.turn_started_at', $before['turn_started_at']);
    flGuess($this, $code, $hA, ['title' => 'definitely not a title'])->assertOk()->assertJsonPath('data.accepted', false);
    Event::assertNotDispatched(FloorCardSolved::class);
});

test('pass costs elapsed + 3s, reveals the card, and a pass with <3s left flags out', function () {
    [$code, $hA, $A, $hB, $B] = flStarted($this);
    $card = flCard($code);
    flAdvanceMs(2000);

    $this->postJson(FL_BASE."/{$code}/the-floor/pass", [], $hB)->assertStatus(409);
    $this->postJson(FL_BASE."/{$code}/the-floor/pass", [], $hA)->assertOk()
        ->assertJsonPath("data.clocks_ms.{$A->id}", 40000)
        ->assertJsonPath("data.passes.{$A->id}", 1)
        ->assertJsonPath('data.active_progression_id', $A->id)
        ->assertJsonPath('data.current_card.index', 1)
        ->assertJsonPath('data.recent_cards.0.outcome', 'passed')
        ->assertJsonPath('data.recent_cards.0.display_title', $card['display_title']);
    Event::assertDispatched(FloorCardPassed::class, fn ($e) => $e->broadcastAs() === 'floor.card_passed' && $e->payload['resolved_card']['display_title'] === $card['display_title']);

    flAdvanceMs(38000); // 2s left on A's clock: pass penalty of 3s flags A out
    $this->postJson(FL_BASE."/{$code}/the-floor/pass", [], $hA)->assertOk()
        ->assertJsonPath('data.phase', 'finished')
        ->assertJsonPath("data.clocks_ms.{$A->id}", 0)
        ->assertJsonPath('data.settlement.reason', 'clock_expired')
        ->assertJsonPath('data.settlement.winner_progression_id', $B->id);
    Event::assertDispatched(FloorFinished::class, fn ($e) => $e->payload['settlement']['reason'] === 'clock_expired');
});

test('clock expiry via tick settles ranked Elo once; late guess is rejected', function () {
    [$code, $hA, $A, $hB, $B] = flStarted($this);
    $deadline = Carbon::parse(flRoom($code)->state['phase_ends_at']);
    Carbon::setTestNow($deadline->copy()->addMilliseconds(5));

    // A late correct guess does not count.
    $res = flGuess($this, $code, $hA, ['anime_id' => flCard($code)['anime_id']])->assertOk()->assertJsonPath('data.accepted', false);
    $res->assertJsonPath('data.state.phase', 'finished')->assertJsonPath('data.state.settlement.winner_progression_id', $B->id);

    flTick($this, $code, $hB)->assertOk();
    flTick($this, $code, $hA)->assertOk()->assertJsonPath('data.settlement.reason', 'clock_expired');

    expect(MatchRecord::count())->toBe(1);
    $s = flRoom($code)->state['settlement'];
    expect($s['players'][$B->id]['elo_delta'])->toBeGreaterThan(0)
        ->and($s['players'][$A->id]['elo_delta'])->toBeLessThan(0)
        ->and($s['players'][$B->id]['result'])->toBe('win');
    expect($B->fresh()->elo_rating)->toBeGreaterThan(1000)->and($A->fresh()->elo_rating)->toBeLessThan(1000);
    Event::assertDispatchedTimes(FloorFinished::class, 1);
    expect(flRoom($code)->status)->toBe('finished');
});

test('forfeit awards the opponent; unranked private room records elo_delta 0', function () {
    [$hh, $host] = flGuest();
    [$gh, $guest] = flGuest();
    $code = $this->postJson(FL_BASE, ['game_type' => 'the_floor', 'mode' => 'pvp_1v1', 'settings' => ['category' => 'auto', 'clock_seconds' => 90]], $hh)->assertCreated()->json('data.code');
    $this->postJson(FL_BASE."/{$code}/join", [], $gh)->assertOk();
    $this->postJson(FL_BASE."/{$code}/ready", ['is_ready' => true], $gh)->assertOk();
    $this->postJson(FL_BASE."/{$code}/start", [], $hh)->assertOk();
    expect(flRoom($code)->state['starting_clock_ms'])->toBe(60000); // clamped 30..60

    flAdvanceMs(3000);
    flTick($this, $code, $hh)->assertOk()->assertJsonPath('data.phase', 'duel_active');
    $this->postJson(FL_BASE."/{$code}/the-floor/forfeit", [], $hh)->assertOk()
        ->assertJsonPath('data.settlement.reason', 'forfeit')
        ->assertJsonPath('data.settlement.winner_progression_id', $guest->id);

    $match = MatchRecord::firstOrFail();
    expect($match->is_ranked)->toBeFalse()->and($match->mode)->toBe('pvp_1v1')
        ->and($match->participants->pluck('elo_delta')->all())->each->toBe(0);
    expect($host->fresh()->elo_rating)->toBe(1000);
    $this->getJson(FL_BASE."/{$code}/the-floor/suggest?q=Floor", $gh)->assertOk()->assertJsonCount(6, 'data');
    $this->getJson(FL_BASE."/{$code}/the-floor/suggest?q=F", $gh)->assertOk()->assertJsonCount(0, 'data');
});
