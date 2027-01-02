<?php

use App\Models\Anime;
use App\Models\GameRoom;
use App\Models\PlayerProgression;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('leaving a live ranked match forfeits it instead of freezing it', function () {
    foreach (range(1, 24) as $n) {
        Anime::factory()->create([
            'title' => "Series Number {$n}", 'year' => 2000 + $n, 'score' => 6 + $n * 0.1,
            'episodes' => 10 + $n, 'popularity' => $n, 'studios' => ['Studio '.($n % 6)],
        ]);
    }
    [$a, $b] = [guest(), guest()];
    $this->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'anime_blitz_duel'], $a)->assertOk();
    $code = $this->postJson('/api/v1/multiplayer/queue/join', ['game_type' => 'anime_blitz_duel'], $b)
        ->assertOk()->json('data.room.code');

    $this->postJson("/api/v1/multiplayer/rooms/{$code}/leave", [], $a)->assertOk()->assertJsonPath('data.status', 'finished');

    $elo = fn (array $h) => (int) PlayerProgression::where('guest_uuid', $h['X-Guest-UUID'])->value('elo_rating');
    expect($elo($a))->toBeLessThan(1000)->and($elo($b))->toBeGreaterThan(1000)
        ->and(GameRoom::where('code', $code)->sole()->players()->count())->toBe(2);
});

test('a private room is never ranked, whatever the client asks for', function () {
    $this->postJson('/api/v1/multiplayer/rooms', ['game_type' => 'anime_blitz_duel', 'mode' => 'pvp_1v1', 'is_ranked' => true], guest())
        ->assertCreated()->assertJsonPath('data.is_ranked', false);
});

test('password guessing is rate limited per account', function () {
    $try = fn (string $email) => $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'wrong-password']);

    foreach (range(1, 5) as $ignored) {
        $try('victim@example.com')->assertStatus(422);
    }
    $try('Victim@example.com')->assertStatus(429);
    $try('other@example.com')->assertStatus(422);
});
