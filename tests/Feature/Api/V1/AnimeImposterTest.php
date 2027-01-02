<?php

use App\Models\AuctionCharacter;
use App\Models\ImposterRoom;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const IMPOSTER_URL = '/api/v1/arcade/imposter/rooms';

beforeEach(function () {
    Http::preventStrayRequests();

    foreach ([['Monkey D. Luffy', 'One Piece'], ['Gojo Satoru', 'Jujutsu Kaisen'], ['Levi Ackerman', 'Attack on Titan']] as $i => [$name, $title]) {
        AuctionCharacter::create([
            'name' => $name,
            'anime_title' => $title,
            'image_url' => "https://img.test/{$i}.jpg",
            'vague_clue' => 'Shonen Mentor',
            'power_level' => 70,
            'stats' => ['attack' => 50, 'speed' => 50, 'iq' => 50, 'hax' => 50, 'durability' => 50],
        ]);
    }
});

/** @return array{0: string, 1: list<array{0: array<string, string>}>} */
function imposterLobby(int $players = 3, bool $hint = false): array
{
    $host = guest();
    $code = test()->postJson(IMPOSTER_URL, [
        'player_name' => 'Host', 'clue_cycles' => 2, 'imposter_hint_enabled' => $hint,
    ], $host)->assertCreated()->json('data.code');

    $headers = [$host];
    for ($i = 1; $i < $players; $i++) {
        $h = guest();
        test()->postJson(IMPOSTER_URL."/{$code}/join", ['player_name' => "P{$i}"], $h)->assertOk();
        $headers[] = $h;
    }

    return [$code, $headers];
}

function imposterStarted(int $players = 3, bool $hint = false): array
{
    [$code, $headers] = imposterLobby($players, $hint);
    test()->postJson(IMPOSTER_URL."/{$code}/start", [], $headers[0])->assertOk();

    return [$code, $headers, ImposterRoom::where('code', $code)->firstOrFail()];
}

function headerFor(array $headers, string $uuid): array
{
    foreach ($headers as $h) {
        if ($h['X-Guest-UUID'] === $uuid) {
            return $h;
        }
    }
    throw new RuntimeException('unknown uuid');
}

/** The room-local id the API uses for a player. */
function imposterId(string $code, string $uuid): int
{
    return (int) ImposterRoom::where('code', $code)->firstOrFail()->playerId($uuid);
}

/** Plays every clue turn with unique words until voting opens. */
function playAllClues(string $code, array $headers): void
{
    $n = 0;
    while (($room = ImposterRoom::where('code', $code)->firstOrFail())->status === 'clues') {
        test()->postJson(IMPOSTER_URL."/{$code}/clue", ['word' => 'clue'.chr(97 + $n++)], headerFor($headers, (string) $room->activePlayerUuid()))
            ->assertOk();
    }
}

it('runs a full 3-player room flow', function () {
    [$code, $headers] = imposterLobby();

    // Under 3 players cannot start.
    [$smallCode, $smallHeaders] = imposterLobby(2);
    $this->postJson(IMPOSTER_URL."/{$smallCode}/start", [], $smallHeaders[0])->assertStatus(422);

    // Only the host can start.
    $this->postJson(IMPOSTER_URL."/{$code}/start", [], $headers[1])->assertForbidden();
    $this->postJson(IMPOSTER_URL."/{$code}/start", [], $headers[0])->assertOk()->assertJsonPath('data.status', 'clues');

    playAllClues($code, $headers);

    $room = ImposterRoom::where('code', $code)->firstOrFail();
    expect($room->status)->toBe('voting')->and($room->clues_json)->toHaveCount(6);

    $imposter = $room->imposter_uuid;
    foreach ($headers as $h) {
        $uuid = $h['X-Guest-UUID'];
        $target = $uuid === $imposter ? collect($headers)->pluck('X-Guest-UUID')->first(fn ($u) => $u !== $uuid) : $imposter;
        $this->postJson(IMPOSTER_URL."/{$code}/vote", ['target_id' => imposterId($code, $target)], $h)->assertOk();
    }

    $this->getJson(IMPOSTER_URL."/{$code}", $headers[0])
        ->assertOk()
        ->assertJsonPath('data.status', 'result')
        ->assertJsonPath('data.result.winner', 'crew')
        ->assertJsonPath('data.result.imposter_id', imposterId($code, $imposter))
        ->assertJsonStructure(['data' => [
            'code', 'status', 'host_id', 'me_id', 'clue_rounds', 'imposter_hint', 'round',
            'turn_player_id', 'turn_ends_at', 'server_now', 'clues', 'me' => ['role', 'character', 'hint'],
            'players' => [['id', 'name', 'has_voted']],
            'result' => ['imposter_id', 'imposter_name', 'voted_out_id', 'caught', 'winner', 'character', 'votes'],
        ]]);
});

it('keeps the imposter blind and never leaks identity before the round ends', function () {
    [$code, $headers, $room] = imposterStarted(3, true);
    $imposterHeaders = headerFor($headers, (string) $room->imposter_uuid);
    $crewHeaders = collect($headers)->first(fn ($h) => $h['X-Guest-UUID'] !== $room->imposter_uuid);
    $name = $room->character->name;

    $imposterRes = $this->getJson(IMPOSTER_URL."/{$code}", $imposterHeaders)->assertOk();
    $imposterRes->assertJsonPath('data.me.role', 'imposter')
        ->assertJsonPath('data.me.character', null)
        ->assertJsonPath('data.me.hint', 'Shonen Mentor')
        ->assertJsonPath('data.result', null);
    expect($imposterRes->getContent())->not->toContain($name)->not->toContain('character_id')->not->toContain('imposter_uuid');

    $crewRes = $this->getJson(IMPOSTER_URL."/{$code}", $crewHeaders)->assertOk();
    $crewRes->assertJsonPath('data.me.role', 'crew')
        ->assertJsonPath('data.me.character.name', $name)
        ->assertJsonPath('data.me.hint', null);
    expect($crewRes->getContent())->not->toContain('imposter_uuid');

    // Outsiders cannot spy on the room.
    $this->getJson(IMPOSTER_URL."/{$code}", guest())->assertForbidden();
});

it('hides the hint unless enabled', function () {
    [$code, $headers, $room] = imposterStarted(3, false);

    $this->getJson(IMPOSTER_URL."/{$code}", headerFor($headers, (string) $room->imposter_uuid))
        ->assertJsonPath('data.me.hint', null);
});

it('never lets the imposter go first', function () {
    for ($i = 0; $i < 30; $i++) {
        [, , $room] = imposterStarted(3);
        expect($room->turn_order_json[0])->not->toBe($room->imposter_uuid);
    }
});

it('rejects duplicate, multi-word and secret-revealing clues', function () {
    [$code, $headers, $room] = imposterStarted();
    $url = IMPOSTER_URL."/{$code}/clue";
    $turn = fn () => headerFor($headers, (string) ImposterRoom::where('code', $code)->firstOrFail()->activePlayerUuid());

    // Not your turn.
    $other = collect($headers)->first(fn ($h) => $h['X-Guest-UUID'] !== $room->activePlayerUuid());
    $this->postJson($url, ['word' => 'pirate'], $other)->assertStatus(409);

    // Multi-word / bad chars / too long.
    $this->postJson($url, ['word' => 'two words'], $turn())->assertStatus(422);
    $this->postJson($url, ['word' => 'bad!'], $turn())->assertStatus(422);
    $this->postJson($url, ['word' => str_repeat('a', 25)], $turn())->assertStatus(422);

    // Secret name / title (full, partial, plural).
    $secret = $room->character;
    $words = array_merge(explode(' ', $secret->name), explode(' ', $secret->anime_title), [str_replace(' ', '', $secret->name)]);
    foreach ($words as $w) {
        $w = preg_replace('/[^A-Za-z0-9]/', '', $w);
        if (strlen($w) >= 3) {
            $this->postJson($url, ['word' => $w], $turn())->assertStatus(422);
        }
    }
    $this->postJson($url, ['word' => strtoupper(explode(' ', $secret->name)[0])], $turn())->assertStatus(422);

    // Valid, then duplicate (case and trailing "s" insensitive).
    $this->postJson($url, ['word' => ' Hat '], $turn())->assertOk();
    $this->postJson($url, ['word' => 'hats'], $turn())->assertStatus(422)->assertJsonValidationErrors(['word']);
    expect(ImposterRoom::where('code', $code)->firstOrFail()->clues_json)->toHaveCount(1);
});

it('crew wins when the imposter is voted out', function () {
    [$code, $headers, $room] = imposterStarted();
    playAllClues($code, $headers);
    $others = collect($headers)->pluck('X-Guest-UUID')->reject(fn ($u) => $u === $room->imposter_uuid)->values();

    // Self-vote is rejected.
    $this->postJson(IMPOSTER_URL."/{$code}/vote", ['target_id' => imposterId($code, $others[0])], headerFor($headers, $others[0]))->assertStatus(422);

    $this->postJson(IMPOSTER_URL."/{$code}/vote", ['target_id' => imposterId($code, $room->imposter_uuid)], headerFor($headers, $others[0]))->assertOk();
    // Vote is locked.
    $this->postJson(IMPOSTER_URL."/{$code}/vote", ['target_id' => imposterId($code, $room->imposter_uuid)], headerFor($headers, $others[0]))->assertStatus(409);
    $this->postJson(IMPOSTER_URL."/{$code}/vote", ['target_id' => imposterId($code, $room->imposter_uuid)], headerFor($headers, $others[1]))->assertOk();
    $this->postJson(IMPOSTER_URL."/{$code}/vote", ['target_id' => imposterId($code, $others[0])], headerFor($headers, (string) $room->imposter_uuid))
        ->assertOk()
        ->assertJsonPath('data.result.caught', true)
        ->assertJsonPath('data.result.winner', 'crew')
        ->assertJsonPath('data.result.voted_out_id', imposterId($code, $room->imposter_uuid))
        ->assertJsonPath('data.result.character.name', $room->character->name);
});

it('imposter wins on a wrong accusation or a tie', function () {
    [$code, $headers, $room] = imposterStarted();
    playAllClues($code, $headers);
    $others = collect($headers)->pluck('X-Guest-UUID')->reject(fn ($u) => $u === $room->imposter_uuid)->values();

    // 1 vote each: a three-way tie, so no majority.
    $this->postJson(IMPOSTER_URL."/{$code}/vote", ['target_id' => imposterId($code, $others[1])], headerFor($headers, $others[0]))->assertOk();
    $this->postJson(IMPOSTER_URL."/{$code}/vote", ['target_id' => imposterId($code, $room->imposter_uuid)], headerFor($headers, $others[1]))->assertOk();
    $this->postJson(IMPOSTER_URL."/{$code}/vote", ['target_id' => imposterId($code, $others[0])], headerFor($headers, (string) $room->imposter_uuid))
        ->assertJsonPath('data.result.winner', 'imposter')
        ->assertJsonPath('data.result.voted_out_id', null);

    // Wrong accusation with a clear majority.
    [$code2, $headers2, $room2] = imposterStarted();
    playAllClues($code2, $headers2);
    $crew = collect($headers2)->pluck('X-Guest-UUID')->reject(fn ($u) => $u === $room2->imposter_uuid)->values();
    $this->postJson(IMPOSTER_URL."/{$code2}/vote", ['target_id' => imposterId($code2, $crew[1])], headerFor($headers2, $crew[0]))->assertOk();
    $this->postJson(IMPOSTER_URL."/{$code2}/vote", ['target_id' => imposterId($code2, $crew[0])], headerFor($headers2, $crew[1]))->assertOk();
    $this->postJson(IMPOSTER_URL."/{$code2}/vote", ['target_id' => imposterId($code2, $crew[1])], headerFor($headers2, (string) $room2->imposter_uuid))
        ->assertJsonPath('data.result.caught', false)
        ->assertJsonPath('data.result.winner', 'imposter')
        ->assertJsonPath('data.result.voted_out_id', imposterId($code2, $crew[1]));
});

it('auto-skips expired clue turns on poll and tallies expired voting', function () {
    [$code, $headers, $room] = imposterStarted();
    $room->update(['turn_ends_at' => now()->subSecond()]);

    $res = $this->getJson(IMPOSTER_URL."/{$code}", $headers[0])->assertOk();
    $res->assertJsonPath('data.clues.0.word', '...');
    expect($room->refresh()->current_turn_index)->toBe(1);

    playAllClues($code, $headers);
    ImposterRoom::where('code', $code)->update(['turn_ends_at' => now()->subSecond()]);

    $this->getJson(IMPOSTER_URL."/{$code}", $headers[0])
        ->assertJsonPath('data.status', 'result')
        ->assertJsonPath('data.result.winner', 'imposter');
});

it('starts a fresh round with the same players and a new character', function () {
    [$code, $headers, $room] = imposterStarted();
    $first = $room->character_id;

    $this->postJson(IMPOSTER_URL."/{$code}/next", [], $headers[0])->assertStatus(409);

    playAllClues($code, $headers);
    ImposterRoom::where('code', $code)->update(['turn_ends_at' => now()->subSecond()]);
    $this->getJson(IMPOSTER_URL."/{$code}", $headers[0]);

    $this->postJson(IMPOSTER_URL."/{$code}/next", [], $headers[1])->assertForbidden();
    $this->postJson(IMPOSTER_URL."/{$code}/next", [], $headers[0])
        ->assertOk()
        ->assertJsonPath('data.status', 'clues')
        ->assertJsonCount(3, 'data.players')
        ->assertJsonPath('data.clues', []);

    $fresh = ImposterRoom::where('code', $code)->firstOrFail();
    expect($fresh->character_id)->not->toBe($first)
        ->and($fresh->turn_order_json[0])->not->toBe($fresh->imposter_uuid);
});

it('never sends a guest uuid, which is a player credential', function () {
    [$code, $headers, $room] = imposterStarted(4);
    $seen = fn () => collect($headers)->map(fn ($h) => test()->getJson(IMPOSTER_URL."/{$code}", $h)->assertOk()->getContent())->implode('');
    $uuids = collect($headers)->pluck('X-Guest-UUID');

    $bodies = $seen();
    playAllClues($code, $headers);
    $bodies .= $seen();
    ImposterRoom::where('code', $code)->update(['turn_ends_at' => now()->subSecond()]);
    $bodies .= $seen();

    expect(ImposterRoom::where('code', $code)->value('status'))->toBe('finished');
    $uuids->each(fn (string $uuid) => expect($bodies)->not->toContain($uuid));
});

it('moves the host and keeps playing when a crew member leaves', function () {
    [$code, $headers, $room] = imposterStarted(5);
    $host = $headers[0]['X-Guest-UUID'];
    // Make sure the host is crew for this test.
    $room->update(['imposter_uuid' => $headers[4]['X-Guest-UUID']]);

    $this->postJson(IMPOSTER_URL."/{$code}/leave", [], $headers[0])->assertNoContent();
    $this->postJson(IMPOSTER_URL."/{$code}/leave", [], $headers[0])->assertNoContent();

    $this->getJson(IMPOSTER_URL."/{$code}", $headers[1])
        ->assertJsonPath('data.status', 'clues')
        ->assertJsonCount(4, 'data.players')
        ->assertJsonPath('data.host_id', imposterId($code, $headers[1]['X-Guest-UUID']));

    playAllClues($code, $headers);
    $done = $room->refresh();
    expect($done->status)->toBe('voting')
        ->and(collect($done->clues_json)->pluck('player_uuid'))->not->toContain($host)
        ->and($done->clues_json)->toHaveCount(8);
});

it('gives the crew the win when the imposter leaves', function () {
    [$code, $headers, $room] = imposterStarted(4);
    $imposter = headerFor($headers, (string) $room->imposter_uuid);
    $crew = collect($headers)->first(fn ($h) => $h !== $imposter);

    $this->postJson(IMPOSTER_URL."/{$code}/leave", [], $imposter)->assertNoContent();

    $res = $this->getJson(IMPOSTER_URL."/{$code}", $crew)
        ->assertJsonPath('data.status', 'result')
        ->assertJsonPath('data.result.winner', 'crew');
    expect($res->json('data.result.imposter_name'))->not->toBeNull();
});

it('returns to the lobby below three players and deletes an empty room', function () {
    [$code, $headers, $room] = imposterStarted(3);
    $crew = collect($headers)->first(fn ($h) => $h['X-Guest-UUID'] !== $room->imposter_uuid);
    $rest = collect($headers)->reject(fn ($h) => $h === $crew)->values();

    $this->postJson(IMPOSTER_URL."/{$code}/leave", [], $crew)->assertNoContent();
    $this->getJson(IMPOSTER_URL."/{$code}", $rest[0])->assertJsonPath('data.status', 'lobby');

    $rest->each(fn ($h) => $this->postJson(IMPOSTER_URL."/{$code}/leave", [], $h)->assertNoContent());
    expect(ImposterRoom::where('code', $code)->exists())->toBeFalse();
});

it('deals a random character for pass the phone', function () {
    $this->getJson('/api/v1/arcade/imposter/characters/random', guest())
        ->assertOk()
        ->assertJsonStructure(['data' => ['name', 'series', 'image_url']]);
});

it('counts a finished round for the streak of players who voted', function () {
    [$code, $headers, $room] = imposterStarted();
    playAllClues($code, $headers);
    $voter = collect($headers)->first(fn ($h) => $h['X-Guest-UUID'] !== $room->imposter_uuid);
    $idle = collect($headers)->first(fn ($h) => $h !== $voter);

    $this->postJson(IMPOSTER_URL."/{$code}/vote", ['target_id' => imposterId($code, $room->imposter_uuid)], $voter)->assertOk();
    $room->refresh()->update(['turn_ends_at' => now()->subSecond()]);
    $this->getJson(IMPOSTER_URL."/{$code}", $voter)->assertJsonPath('data.result.winner', 'crew');

    $this->getJson('/api/v1/progression/me', $voter)
        ->assertJsonPath('data.current_streak', 1)
        ->assertJsonPath('data.played_today', ['anime_imposter']);
    $this->getJson('/api/v1/progression/me', $idle)->assertJsonPath('data.current_streak', 0);
});
