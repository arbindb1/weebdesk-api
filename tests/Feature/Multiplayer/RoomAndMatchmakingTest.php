<?php

use App\Events\Multiplayer\MatchFound;
use App\Events\Multiplayer\RoomStateChanged;
use App\Events\Multiplayer\RoomUpdated;
use App\Models\Anime;
use App\Models\GameRoom;
use App\Models\MatchmakingTicket;
use App\Models\PlayerProgression;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function mpGuest(int $elo = 1000): array
{
    $uuid = (string) Str::uuid();
    $p = PlayerProgression::create(['guest_uuid' => $uuid, 'elo_rating' => $elo]);

    return [['X-Guest-UUID' => $uuid], $p];
}

function mpChannels($event): array
{
    $on = $event->broadcastOn();

    return array_map(fn (PrivateChannel $c) => $c->name, is_array($on) ? $on : [$on]);
}

afterEach(fn () => Carbon::setTestNow());

test('private room lifecycle: create, join, ready, start, host migration, cancel', function () {
    Event::fake([RoomUpdated::class, RoomStateChanged::class]);
    Anime::factory()->count(12)->create(['image_url' => 'https://img.test/p.jpg']);
    [$hh, $host] = mpGuest();
    [$gh, $guest] = mpGuest();

    $res = $this->postJson('/api/v1/multiplayer/rooms', ['game_type' => 'the_floor', 'mode' => 'pvp_1v1'], $hh)
        ->assertCreated()
        ->assertJsonPath('data.status', 'waiting')
        ->assertJsonPath('data.is_host', true)
        ->assertJsonPath('data.max_players', 2)
        ->assertJsonPath('data.players.0.seat_number', 1);
    $code = $res->json('data.code');
    expect($code)->toMatch('/^[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{6}$/')
        ->and($res->json('data.ws_channel'))->toBe("private-room.{$code}");
    Event::assertDispatched(RoomUpdated::class, fn ($e) => mpChannels($e) === ["private-room.{$code}"] && $e->broadcastAs() === 'room.updated');

    $this->getJson("/api/v1/multiplayer/rooms/{$code}", $gh)->assertForbidden();

    $this->postJson("/api/v1/multiplayer/rooms/{$code}/join", [], $gh)
        ->assertOk()->assertJsonCount(2, 'data.players')->assertJsonPath('data.is_host', false);
    $this->postJson("/api/v1/multiplayer/rooms/{$code}/join", [], $gh)->assertOk()->assertJsonCount(2, 'data.players');

    [$xh] = mpGuest();
    $this->postJson("/api/v1/multiplayer/rooms/{$code}/join", [], $xh)->assertStatus(409);

    // Start is rejected until the guest is ready, and only the host can start.
    $this->postJson("/api/v1/multiplayer/rooms/{$code}/start", [], $hh)->assertStatus(422);
    $this->postJson("/api/v1/multiplayer/rooms/{$code}/start", [], $gh)->assertForbidden();
    Event::assertNotDispatched(RoomStateChanged::class);

    $this->postJson("/api/v1/multiplayer/rooms/{$code}/ready", ['is_ready' => true], $gh)
        ->assertOk()->assertJsonPath('data.players.1.is_ready', true);

    $this->postJson("/api/v1/multiplayer/rooms/{$code}/start", [], $hh)
        ->assertOk()->assertJsonPath('data.status', 'countdown');
    Event::assertDispatched(RoomStateChanged::class, fn ($e) => mpChannels($e) === ["private-room.{$code}"]
        && $e->broadcastAs() === 'room.state_changed'
        && $e->broadcastWith()['room_code'] === $code
        && $e->broadcastWith()['status'] === 'countdown'
        && $e->broadcastWith()['started_at'] !== null);

    // Host migration + cancellation on a fresh waiting room.
    $code2 = $this->postJson('/api/v1/multiplayer/rooms', ['game_type' => 'fibbage', 'mode' => 'party'], $hh)->json('data.code');
    $this->postJson("/api/v1/multiplayer/rooms/{$code2}/join", [], $gh)->assertOk();
    $this->postJson("/api/v1/multiplayer/rooms/{$code2}/leave", [], $hh)->assertOk();
    expect(GameRoom::where('code', $code2)->value('host_progression_id'))->toBe($guest->id);
    $this->postJson("/api/v1/multiplayer/rooms/{$code2}/leave", [], $gh)
        ->assertOk()->assertJsonPath('data.status', 'cancelled');
});

test('room snapshot loads players without N+1 queries', function () {
    [$hh] = mpGuest();
    $code = $this->postJson('/api/v1/multiplayer/rooms', ['game_type' => 'fibbage', 'mode' => 'party'], $hh)->json('data.code');
    foreach (range(1, 5) as $_) {
        [$h] = mpGuest();
        $this->postJson("/api/v1/multiplayer/rooms/{$code}/join", [], $h)->assertOk();
    }

    DB::enableQueryLog();
    $this->getJson("/api/v1/multiplayer/rooms/{$code}", $hh)->assertOk()->assertJsonCount(6, 'data.players');
    expect(count(DB::getQueryLog()))->toBeLessThan(15);
});

test('broadcast-auth signs only own player channel and joined rooms', function () {
    config(['reverb.apps.apps.0.key' => 'test-key', 'reverb.apps.apps.0.secret' => 'test-secret']);
    [$ah, $a] = mpGuest();
    [$bh, $b] = mpGuest();
    $code = $this->postJson('/api/v1/multiplayer/rooms', ['game_type' => 'the_floor', 'mode' => 'pvp_1v1'], $ah)->json('data.code');

    $auth = fn (array $h, string $channel) => $this->postJson('/api/v1/multiplayer/broadcast-auth', ['socket_id' => '123.456', 'channel_name' => $channel], $h);

    $expected = fn (string $ch) => 'test-key:'.hash_hmac('sha256', "123.456:{$ch}", 'test-secret');

    $auth($ah, "private-player.{$a->id}")->assertOk()->assertExactJson(['auth' => $expected("private-player.{$a->id}")]);
    $auth($ah, "private-room.{$code}")->assertOk()->assertJsonPath('auth', $expected("private-room.{$code}"));

    $auth($ah, "private-player.{$b->id}")->assertForbidden();
    $auth($bh, "private-room.{$code}")->assertForbidden();
    $auth($ah, 'private-other.1')->assertForbidden();
    $this->postJson('/api/v1/multiplayer/broadcast-auth', [], $ah)->assertUnprocessable();
});

test('ranked matchmaking pairs players inside the elo window and widens over time', function () {
    Anime::factory()->count(10)->create(); // poster_snipe_1v1 rooms pre-build their deck
    Event::fake([MatchFound::class, RoomUpdated::class]);
    [$ah, $a] = mpGuest(1000);
    [$bh, $b] = mpGuest(1100);
    [$ch, $c] = mpGuest(1500);

    $this->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'poster_snipe_1v1'], $ah)
        ->assertOk()->assertJsonPath('data.status', 'searching')
        ->assertJsonPath('data.player_channel', "private-player.{$a->id}");

    $this->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'poster_snipe_1v1'], $bh)
        ->assertOk()->assertJsonPath('data.status', 'matched')
        ->assertJsonPath('data.room.mode', 'pvp_1v1')
        ->assertJsonPath('data.room.is_ranked', true)
        ->assertJsonPath('data.room.status', 'countdown')
        ->assertJsonCount(2, 'data.room.players');

    $room = GameRoom::first();
    expect($room->is_ranked)->toBeTrue()->and($room->players()->where('is_ready', true)->count())->toBe(2)
        ->and(MatchmakingTicket::where('status', 'matched')->where('matched_room_id', $room->id)->count())->toBe(2);

    Event::assertDispatched(MatchFound::class, 2);
    foreach ([$a, $b] as $p) {
        Event::assertDispatched(MatchFound::class, fn ($e) => mpChannels($e) === ["private-player.{$p->id}"]
            && $e->broadcastAs() === 'match.found'
            && $e->broadcastWith()['room']['code'] === $room->code);
    }

    // A waiting player's status poll returns the matched room.
    $this->getJson('/api/v1/multiplayer/queue/status', $ah)->assertJsonPath('data.status', 'matched')->assertJsonPath('data.room.code', $room->code);

    // C (1500) is far outside ±150 of D (1250): both keep searching until the window widens.
    [$dh] = mpGuest(1250);
    $this->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'poster_snipe_1v1'], $ch)->assertJsonPath('data.status', 'searching');
    $this->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'poster_snipe_1v1'], $dh)->assertJsonPath('data.status', 'searching');
    expect(GameRoom::count())->toBe(1);

    Carbon::setTestNow(now()->addSeconds(16)); // diff 250 <= widened ±400
    $this->getJson('/api/v1/multiplayer/queue/status', $dh)->assertJsonPath('data.status', 'matched');
    expect(GameRoom::count())->toBe(2);
});

test('leaving the queue cancels the ticket and cleanup expires stale tickets and rooms', function () {
    [$ah] = mpGuest();
    $this->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'anime_chain'], $ah)->assertJsonPath('data.status', 'searching');
    $this->deleteJson('/api/v1/multiplayer/queue/leave', [], $ah)->assertOk();
    expect(MatchmakingTicket::first()->status)->toBe('cancelled');

    $this->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'anime_chain'], $ah)->assertOk();
    $this->postJson('/api/v1/multiplayer/rooms', ['game_type' => 'anime_chain', 'mode' => 'pvp_1v1'], $ah)->assertCreated();

    Carbon::setTestNow(now()->addMinutes(31));
    Artisan::call('multiplayer:cleanup-stale');

    expect(MatchmakingTicket::where('status', 'expired')->count())->toBe(1)
        ->and(GameRoom::first()->status)->toBe('cancelled');
});
