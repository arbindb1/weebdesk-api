<?php

use App\Models\Anime;
use App\Models\GameRoom;
use App\Models\PlayerProgression;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function hardGuest(): array
{
    $uuid = (string) Str::uuid();

    return [['X-Guest-UUID' => $uuid], PlayerProgression::create(['guest_uuid' => $uuid])];
}

function hardAuth(array $headers, string $code)
{
    return test()->postJson('/api/v1/multiplayer/broadcast-auth', ['socket_id' => '1.2', 'channel_name' => "private-room.{$code}"], $headers);
}

it('rejects non-members, kicked players and leavers from the room channel', function () {
    [$host] = hardGuest();
    [$friend, $f] = hardGuest();
    [$stranger] = hardGuest();
    $code = $this->postJson('/api/v1/multiplayer/rooms', ['game_type' => 'the_floor', 'mode' => 'pvp_1v1'], $host)->json('data.code');
    $this->postJson("/api/v1/multiplayer/rooms/{$code}/join", [], $friend)->assertOk();

    hardAuth($friend, $code)->assertOk();
    hardAuth($stranger, $code)->assertForbidden();

    $this->postJson("/api/v1/multiplayer/rooms/{$code}/kick", ['progression_id' => $f->id], $host)->assertOk();
    hardAuth($friend, $code)->assertForbidden();

    // A mid-match leaver keeps the seat row for the standings but not the channel.
    $this->postJson("/api/v1/multiplayer/rooms/{$code}/join", [], $friend)->assertOk();
    GameRoom::where('code', $code)->update(['state' => json_encode(['left_progression_ids' => [$f->id]])]);
    hardAuth($friend, $code)->assertForbidden();
    hardAuth($host, $code)->assertOk();
});

it('reports healthy only with a reachable database and a playable catalog', function () {
    $this->getJson('/api/v1/health')->assertStatus(503)->assertJsonPath('database', 'up');

    Anime::factory()->count(10)->create();
    $this->getJson('/api/v1/health')->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonStructure(['status', 'database', 'timestamp']);

    // Point the app at a connection that cannot exist, then restore it for the test teardown.
    $default = config('database.default');
    config(['database.default' => 'secret-host']);
    $response = $this->getJson('/api/v1/health');
    config(['database.default' => $default]);

    $response->assertStatus(503)->assertJsonPath('database', 'down');
    expect($response->getContent())->not->toContain('secret-host');
});

it('gives players on one IP independent buckets', function () {
    config(['rate_limits.game.poll' => 2]);
    [$a] = hardGuest();
    [$b] = hardGuest();
    $url = '/api/v1/multiplayer/active-room';

    $this->getJson($url, $a)->assertOk();
    $this->getJson($url, $a)->assertOk();
    $this->getJson($url, $a)->assertTooManyRequests();
    $this->getJson($url, $b)->assertOk();
});

it('still caps one network that rotates guest UUIDs', function () {
    config(['rate_limits.game.poll' => 1, 'rate_limits.game.players_per_ip' => 3]);

    foreach (range(1, 3) as $_) {
        $this->getJson('/api/v1/multiplayer/active-room', guest())->assertOk();
    }
    $this->getJson('/api/v1/multiplayer/active-room', guest())->assertTooManyRequests();
});

it('puts every multiplayer and pass-and-play route behind exactly one game limiter', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($r) => Str::startsWith($r->uri(), ['api/v1/multiplayer', 'api/v1/pass-and-play']));

    expect($routes->count())->toBeGreaterThan(40);
    foreach ($routes as $route) {
        $throttles = array_values(array_filter($route->gatherMiddleware(), fn ($m) => Str::startsWith($m, 'throttle:')));
        expect($throttles)->toHaveCount(1, $route->uri())
            ->and($throttles[0])->toStartWith('throttle:game-');
    }
});

it('does not name internal models when a room code is unknown', function () {
    config(['app.debug' => false]);

    $this->getJson('/api/v1/multiplayer/rooms/ZZZZZZ/preview', guest())
        ->assertNotFound()->assertExactJson(['message' => 'Room not found.']);
});

it('schedules stale cleanup every five minutes without overlap', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'multiplayer:cleanup-stale'));

    expect($event->expression)->toBe('*/5 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});
