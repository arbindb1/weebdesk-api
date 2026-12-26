<?php

use App\Events\Multiplayer\RoomPlayerKicked;
use App\Events\Multiplayer\RoomRematchOffered;
use App\Events\Multiplayer\RoomUpdated;
use App\Models\GameRoom;
use App\Models\PlayerProgression;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const POL_BASE = '/api/v1/multiplayer';

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-26 12:00:00', 'UTC'));
    Event::fake([RoomUpdated::class, RoomRematchOffered::class, RoomPlayerKicked::class]);
});

afterEach(fn () => Carbon::setTestNow());

function polGuest(): array
{
    $uuid = (string) Str::uuid();

    return [['X-Guest-UUID' => $uuid], PlayerProgression::create(['guest_uuid' => $uuid])];
}

/** @param array<int, PlayerProgression> $players first is host */
function polRoom(array $players, string $status = 'waiting', array $attrs = []): GameRoom
{
    $room = GameRoom::create(array_merge([
        'code' => strtoupper(Str::random(6)),
        'game_type' => 'anime_blitz_duel',
        'mode' => 'pvp_1v1',
        'is_ranked' => false,
        'status' => $status,
        'host_progression_id' => $players[0]->id,
        'max_players' => 2,
        'min_players' => 2,
        'expires_at' => Carbon::now()->addMinutes(30),
    ], $attrs));
    foreach ($players as $i => $p) {
        $room->players()->create(['player_progression_id' => $p->id, 'seat_number' => $i + 1, 'is_ready' => $i === 0, 'joined_at' => Carbon::now()]);
    }

    return $room;
}

it('rematches a finished ranked room as one unranked room and auto-joins the opponent', function () {
    [$ha, $a] = polGuest();
    [$hb, $b] = polGuest();
    $old = polRoom([$a, $b], 'finished', ['is_ranked' => true, 'state' => ['winner' => $a->id]]);

    $first = $this->postJson(POL_BASE."/rooms/{$old->code}/rematch", [], $ha)->assertOk();
    expect($first->json('data.created'))->toBeTrue()
        ->and($first->json('data.rematch_room.is_ranked'))->toBeFalse()
        ->and($first->json('data.rematch_room.status'))->toBe('waiting')
        ->and($first->json('data.rematch_room.host_progression_id'))->toBe($a->id);
    $code = $first->json('data.rematch_room.code');
    expect($old->fresh()->state['rematch_room_code'])->toBe($code)
        ->and($old->fresh()->state['winner'])->toBe($a->id);
    Event::assertDispatched(RoomRematchOffered::class, fn ($e) => $e->roomCode === $old->code
        && $e->payload['rematch_room_code'] === $code && $e->payload['offered_by_progression_id'] === $a->id);

    $second = $this->postJson(POL_BASE."/rooms/{$old->code}/rematch", [], $hb)->assertOk();
    expect($second->json('data.created'))->toBeFalse()
        ->and($second->json('data.rematch_room.code'))->toBe($code)
        ->and($second->json('data.rematch_room.players'))->toHaveCount(2);
    expect(GameRoom::count())->toBe(2);

    // Repeat call by an already-seated player stays idempotent.
    $this->postJson(POL_BASE."/rooms/{$old->code}/rematch", [], $hb)->assertOk()->assertJsonPath('data.created', false);
    expect(GameRoom::count())->toBe(2);
});

it('guards rematch by participation and status, and reports a full rematch room', function () {
    [$ha, $a] = polGuest();
    [$hb, $b] = polGuest();
    [$hc] = polGuest();
    $live = polRoom([$a, $b], 'in_progress');
    $this->postJson(POL_BASE."/rooms/{$live->code}/rematch", [], $ha)->assertStatus(409);

    $old = polRoom([$a, $b], 'finished');
    $this->postJson(POL_BASE."/rooms/{$old->code}/rematch", [], $hc)->assertStatus(403);

    $this->postJson(POL_BASE."/rooms/{$old->code}/rematch", [], $ha)->assertOk();
    $new = GameRoom::where('code', $old->fresh()->state['rematch_room_code'])->first();
    [, $c] = polGuest();
    $new->players()->create(['player_progression_id' => $c->id, 'seat_number' => 2, 'joined_at' => Carbon::now()]);
    $this->postJson(POL_BASE."/rooms/{$old->code}/rematch", [], $hb)->assertStatus(409);
});

it('creates a fresh rematch when the previous rematch room was cancelled', function () {
    [$ha, $a] = polGuest();
    [, $b] = polGuest();
    $old = polRoom([$a, $b], 'finished');
    $this->postJson(POL_BASE."/rooms/{$old->code}/rematch", [], $ha)->assertOk();
    $first = $old->fresh()->state['rematch_room_code'];
    GameRoom::where('code', $first)->update(['status' => 'cancelled']);

    $again = $this->postJson(POL_BASE."/rooms/{$old->code}/rematch", [], $ha)->assertOk();
    expect($again->json('data.created'))->toBeTrue()->and($again->json('data.rematch_room.code'))->not->toBe($first);
});

it('returns the active room only while it is live, fresh and not left', function () {
    [$h, $p] = polGuest();
    [, $o] = polGuest();

    $this->getJson(POL_BASE.'/active-room', $h)->assertOk()->assertJsonPath('data.active_room', null);

    $waiting = polRoom([$p, $o]);
    $this->getJson(POL_BASE.'/active-room', $h)->assertJsonPath('data.active_room.code', $waiting->code);

    $waiting->update(['status' => 'in_progress']);
    $this->getJson(POL_BASE.'/active-room', $h)->assertJsonPath('data.active_room.status', 'in_progress');

    foreach (['finished', 'cancelled'] as $status) {
        $waiting->update(['status' => $status]);
        $this->getJson(POL_BASE.'/active-room', $h)->assertJsonPath('data.active_room', null);
    }

    $waiting->update(['status' => 'in_progress']);
    Carbon::setTestNow(Carbon::now()->addMinutes(31));
    $this->getJson(POL_BASE.'/active-room', $h)->assertJsonPath('data.active_room', null);
    Carbon::setTestNow(Carbon::parse('2026-12-26 12:00:00', 'UTC'));

    $party = polRoom([$o, $p], 'in_progress', ['game_type' => 'fibbage', 'mode' => 'party', 'max_players' => 8, 'min_players' => 3,
        'state' => ['left_progression_ids' => [$p->id]]]);
    $waiting->update(['status' => 'cancelled']);
    $this->getJson(POL_BASE.'/active-room', $h)->assertJsonPath('data.active_room', null);
    expect($party->exists)->toBeTrue();
});

it('previews rooms safely without leaking state', function () {
    [$h, $p] = polGuest();
    [$ho, $o] = polGuest();
    $room = polRoom([$o], 'waiting', ['state' => ['secret' => 'x'], 'is_ranked' => true]);

    $res = $this->getJson(POL_BASE."/rooms/{$room->code}/preview", $h)->assertOk();
    expect($res->json('data.can_join'))->toBeTrue()
        ->and($res->json('data.cannot_join_reason'))->toBeNull()
        ->and($res->json('data.player_count'))->toBe(1)
        ->and($res->json('data.host.progression_id'))->toBe($o->id)
        ->and($res->json('data.is_ranked'))->toBeTrue()
        ->and($res->json('data'))->not->toHaveKeys(['state', 'players', 'settings']);
    expect($res->getContent())->not->toContain('secret');

    $room->players()->create(['player_progression_id' => PlayerProgression::create(['guest_uuid' => (string) Str::uuid()])->id, 'seat_number' => 2, 'joined_at' => Carbon::now()]);
    $this->getJson(POL_BASE."/rooms/{$room->code}/preview", $h)->assertJsonPath('data.can_join', false)->assertJsonPath('data.cannot_join_reason', 'ROOM_FULL');
    $this->getJson(POL_BASE."/rooms/{$room->code}/preview", $ho)->assertJsonPath('data.can_join', true);

    $room->update(['status' => 'in_progress']);
    $this->getJson(POL_BASE."/rooms/{$room->code}/preview", $h)->assertJsonPath('data.cannot_join_reason', 'ALREADY_STARTED');
    $room->update(['status' => 'finished']);
    $this->getJson(POL_BASE."/rooms/{$room->code}/preview", $h)->assertJsonPath('data.cannot_join_reason', 'ROOM_CLOSED');
    $this->getJson(POL_BASE.'/rooms/ZZZZZZ/preview', $h)->assertNotFound();
});

it('migrates the host when the host leaves a waiting lobby and cancels on the last leave', function () {
    [$h1, $p1] = polGuest();
    [$h2, $p2] = polGuest();
    [$h3, $p3] = polGuest();
    $room = polRoom([$p1, $p2, $p3], 'waiting', ['mode' => 'party', 'max_players' => 8, 'game_type' => 'fibbage', 'min_players' => 3]);

    $this->postJson(POL_BASE."/rooms/{$room->code}/leave", [], $h1)->assertOk()
        ->assertJsonPath('data.host_progression_id', $p2->id)->assertJsonPath('data.status', 'waiting');
    $room->refresh();
    expect($room->host_progression_id)->toBe($p2->id)
        ->and($room->players()->where('player_progression_id', $p2->id)->first()->is_ready)->toBeTrue();
    Event::assertDispatched(RoomUpdated::class, fn ($e) => $e->room['host_progression_id'] === $p2->id);

    $this->postJson(POL_BASE."/rooms/{$room->code}/leave", [], $h2)->assertOk();
    expect($room->fresh()->host_progression_id)->toBe($p3->id)->and($room->fresh()->status)->toBe('waiting');
    $this->postJson(POL_BASE."/rooms/{$room->code}/leave", [], $h3)->assertOk();
    expect($room->fresh()->status)->toBe('cancelled');
});

it('lets only the host kick players from a waiting room', function () {
    [$h1, $p1] = polGuest();
    [$h2, $p2] = polGuest();
    [$h3, $p3] = polGuest();
    [, $outsider] = polGuest();
    $room = polRoom([$p1, $p2, $p3], 'waiting', ['mode' => 'party', 'max_players' => 8, 'game_type' => 'fibbage', 'min_players' => 3]);
    $url = POL_BASE."/rooms/{$room->code}/kick";

    $this->postJson($url, ['progression_id' => $p3->id], $h2)->assertStatus(403);
    $this->postJson($url, [], $h1)->assertStatus(422);
    $this->postJson($url, ['progression_id' => $p1->id], $h1)->assertStatus(422);
    $this->postJson($url, ['progression_id' => $outsider->id], $h1)->assertStatus(404);

    $res = $this->postJson($url, ['progression_id' => $p3->id], $h1)->assertOk();
    expect($res->json('data.players'))->toHaveCount(2);
    expect($room->players()->count())->toBe(2);
    Event::assertDispatched(RoomPlayerKicked::class, fn ($e) => $e->roomCode === $room->code && $e->kickedProgressionId === $p3->id);
    Event::assertDispatched(RoomUpdated::class, fn ($e) => count($e->room['players']) === 2);

    $room->update(['status' => 'in_progress']);
    $this->postJson($url, ['progression_id' => $p2->id], $h1)->assertStatus(409);
});
