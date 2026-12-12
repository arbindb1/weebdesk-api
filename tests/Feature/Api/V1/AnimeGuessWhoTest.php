<?php

use App\Models\GuessWhoCharacter;
use App\Models\GuessWhoMatch;
use Database\Seeders\GuessWhoCharacterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const GW_URL = '/api/v1/arcade/guess-who/rooms';

beforeEach(function () {
    Http::preventStrayRequests();
    $this->seed(GuessWhoCharacterSeeder::class);
});

/** Human room, both seated; secrets pinned to the first two board characters. */
function gwRoom(bool $picked = true): array
{
    $host = guest();
    $rival = guest();

    $code = test()->postJson(GW_URL, ['player_name' => 'Host'], $host)->json('data.code');
    test()->postJson(GW_URL."/{$code}/join", ['player_name' => 'Rival'], $rival)->assertOk();

    $match = GuessWhoMatch::where('code', $code)->firstOrFail();
    [$a, $b] = $match->board_ids_json;

    if ($picked) {
        test()->postJson(GW_URL."/{$code}/pick", ['character_id' => $a], $host)->assertOk();
        test()->postJson(GW_URL."/{$code}/pick", ['character_id' => $b], $rival)->assertOk();
    }

    return [$code, $host, $rival, $a, $b];
}

it('requires the guest uuid header', function () {
    $this->postJson(GW_URL, ['player_name' => 'Host'])->assertStatus(400);
});

it('seeds 24 characters with every trait key as a boolean', function () {
    expect(GuessWhoCharacter::count())->toBe(24);

    GuessWhoCharacter::all()->each(function (GuessWhoCharacter $c) {
        expect(array_keys($c->traits_json))->toBe(GuessWhoCharacter::TRAITS)
            ->and($c->image_url)->toStartWith('https://cdn.myanimelist.net/images/characters/');
        expect(array_filter($c->traits_json, 'is_bool'))->toHaveCount(12);
    });
});

it('creates a waiting room with a fixed shape and a 16-character board', function () {
    $response = $this->postJson(GW_URL, ['player_name' => 'Host'], guest())
        ->assertCreated()
        ->assertExactJsonStructure(['data' => [
            'code', 'status', 'is_bot_match', 'you',
            'players' => ['p1' => ['name', 'has_picked'], 'p2' => ['name', 'has_picked']],
            'board' => ['*' => ['id', 'name', 'anime_title', 'image_url']],
            'trait_keys', 'your_secret_id', 'current_turn', 'is_your_turn', 'turn_ends_at',
            'history', 'winner', 'secrets' => ['p1', 'p2'],
        ]])
        ->assertJsonPath('data.status', 'waiting')
        ->assertJsonPath('data.you', 'p1')
        ->assertJsonPath('data.players.p2.name', null)
        ->assertJsonPath('data.winner', null);

    expect($response->json('data.code'))->toMatch('/^[A-Z0-9]{6}$/')
        ->and($response->json('data.board'))->toHaveCount(16);
});

it('lets a second guest join once and moves the room to picking', function () {
    $host = guest();
    $code = $this->postJson(GW_URL, ['player_name' => 'Host'], $host)->json('data.code');

    $this->postJson(GW_URL."/{$code}/join", ['player_name' => 'Host'], $host)->assertStatus(422);

    $this->postJson(GW_URL."/{$code}/join", ['player_name' => 'Rival'], guest())
        ->assertOk()
        ->assertJsonPath('data.status', 'picking')
        ->assertJsonPath('data.you', 'p2')
        ->assertJsonPath('data.players.p2.name', 'Rival');

    $this->postJson(GW_URL."/{$code}/join", ['player_name' => 'Late'], guest())->assertStatus(409);
});

it('starts play with p1 on a 25s timer once both players pick', function () {
    [$code, $host, $rival, $a] = gwRoom(false);
    $board = GuessWhoMatch::where('code', $code)->firstOrFail()->board_ids_json;

    $this->postJson(GW_URL."/{$code}/pick", ['character_id' => 999999], $host)->assertStatus(422);

    $this->postJson(GW_URL."/{$code}/pick", ['character_id' => $a], $host)
        ->assertOk()
        ->assertJsonPath('data.status', 'picking')
        ->assertJsonPath('data.your_secret_id', $a);
    $this->postJson(GW_URL."/{$code}/pick", ['character_id' => $a], $host)->assertStatus(409);

    $response = $this->postJson(GW_URL."/{$code}/pick", ['character_id' => $board[1]], $rival)
        ->assertOk()
        ->assertJsonPath('data.status', 'playing')
        ->assertJsonPath('data.current_turn', 'p1')
        ->assertJsonPath('data.is_your_turn', false);

    $seconds = now()->diffInSeconds($response->json('data.turn_ends_at'), true);
    expect($seconds)->toBeGreaterThan(23)->toBeLessThanOrEqual(25);
});

it('never leaks the opponent secret before the match finishes', function () {
    [$code, $host, $rival, $a, $b] = gwRoom();

    $this->getJson(GW_URL."/{$code}", $host)
        ->assertOk()
        ->assertJsonPath('data.your_secret_id', $a)
        ->assertJsonPath('data.secrets.p1', null)
        ->assertJsonPath('data.secrets.p2', null);

    $this->getJson(GW_URL."/{$code}", $rival)->assertJsonPath('data.your_secret_id', $b);

    // A bystander sees no secret at all, and no response carries trait data.
    $spectator = $this->getJson(GW_URL."/{$code}", guest())->assertOk()->assertJsonPath('data.your_secret_id', null);
    expect($spectator->getContent())->not->toContain('traits_json')->not->toContain('has_sword":');

    $this->postJson(GW_URL."/{$code}/guess", ['character_id' => $b], $host)
        ->assertOk()
        ->assertJsonPath('data.status', 'finished')
        ->assertJsonPath('data.secrets.p1', $a)
        ->assertJsonPath('data.secrets.p2', $b);
});

it('answers a trait question truthfully and passes the turn', function () {
    [$code, $host, $rival, $a, $b] = gwRoom();
    $secret = GuessWhoCharacter::findOrFail($b);

    $this->postJson(GW_URL."/{$code}/ask", ['trait_key' => 'is_female'], $rival)->assertStatus(409);
    $this->postJson(GW_URL."/{$code}/ask", ['trait_key' => 'not_a_trait'], $host)->assertStatus(422);

    foreach (GuessWhoCharacter::TRAITS as $trait) {
        $match = GuessWhoMatch::where('code', $code)->firstOrFail();
        $match->update(['current_turn_uuid' => $match->p1_uuid]);

        $this->postJson(GW_URL."/{$code}/ask", ['trait_key' => $trait], $host)
            ->assertOk()
            ->assertJsonPath('data.current_turn', 'p2');

        $entry = collect(GuessWhoMatch::where('code', $code)->firstOrFail()->history_json)->last();
        expect($entry)->toBe(['actor' => 'p1', 'type' => 'ask', 'trait_key' => $trait, 'answer' => $secret->traits_json[$trait]]);
    }

    $match = GuessWhoMatch::where('code', $code)->firstOrFail();
    $match->update(['current_turn_uuid' => $match->p1_uuid]);
    $this->postJson(GW_URL."/{$code}/ask", ['trait_key' => 'has_sword'], $host)->assertStatus(422);
});

it('declares the guesser the winner on a correct final guess', function () {
    [$code, $host, $rival, $a, $b] = gwRoom();

    $this->postJson(GW_URL."/{$code}/guess", ['character_id' => $b], $rival)->assertStatus(409);

    $this->postJson(GW_URL."/{$code}/guess", ['character_id' => $b], $host)
        ->assertOk()
        ->assertJsonPath('data.status', 'finished')
        ->assertJsonPath('data.winner', 'p1')
        ->assertJsonPath('data.history.0.correct', true)
        ->assertJsonPath('data.current_turn', null);

    $this->postJson(GW_URL."/{$code}/ask", ['trait_key' => 'has_sword'], $host)->assertStatus(409);
});

it('hands the win to the opponent on a wrong final guess', function () {
    [$code, $host, $rival, $a, $b] = gwRoom();
    $wrong = collect(GuessWhoMatch::where('code', $code)->firstOrFail()->board_ids_json)->first(fn ($id) => $id !== $b);

    $this->postJson(GW_URL."/{$code}/guess", ['character_id' => $wrong], $host)
        ->assertOk()
        ->assertJsonPath('data.status', 'finished')
        ->assertJsonPath('data.winner', 'p2')
        ->assertJsonPath('data.history.0.correct', false)
        ->assertJsonPath('data.secrets.p2', $b);
});

it('passes the turn when the 25s timer runs out', function () {
    [$code, $host] = gwRoom();
    GuessWhoMatch::where('code', $code)->update(['turn_ends_at' => now()->subSecond()]);

    $this->getJson(GW_URL."/{$code}", $host)
        ->assertOk()
        ->assertJsonPath('data.current_turn', 'p2')
        ->assertJsonPath('data.history.0.type', 'timeout')
        ->assertJsonPath('data.history.0.actor', 'p1');
});

it('starts bot rooms in picking with the bot already seated', function () {
    $host = guest();
    $response = $this->postJson(GW_URL, ['player_name' => 'Host', 'vs_bot' => true], $host)
        ->assertCreated()
        ->assertJsonPath('data.status', 'picking')
        ->assertJsonPath('data.players.p2.name', 'Guess Who Bot')
        ->assertJsonPath('data.players.p2.has_picked', true)
        ->assertJsonPath('data.secrets.p2', null);

    $code = $response->json('data.code');
    $board = GuessWhoMatch::where('code', $code)->firstOrFail()->board_ids_json;

    $this->postJson(GW_URL."/{$code}/join", ['player_name' => 'Intruder'], guest())->assertStatus(409);
    $this->postJson(GW_URL."/{$code}/pick", ['character_id' => $board[0]], $host)
        ->assertOk()
        ->assertJsonPath('data.status', 'playing')
        ->assertJsonPath('data.is_your_turn', true);
});

it('has the bot reply instantly with the most balanced unused trait', function () {
    $host = guest();
    $code = $this->postJson(GW_URL, ['player_name' => 'Host', 'vs_bot' => true], $host)->json('data.code');
    $match = GuessWhoMatch::where('code', $code)->firstOrFail();
    $secret = $match->board_ids_json[0];

    $this->postJson(GW_URL."/{$code}/pick", ['character_id' => $secret], $host)->assertOk();

    $response = $this->postJson(GW_URL."/{$code}/ask", ['trait_key' => 'is_female'], $host)
        ->assertOk()
        ->assertJsonPath('data.current_turn', 'p1')
        ->assertJsonPath('data.is_your_turn', true)
        ->assertJsonCount(2, 'data.history');

    $reply = $response->json('data.history.1');
    $board = GuessWhoCharacter::whereIn('id', $match->board_ids_json)->get();
    $gap = fn (string $t) => abs($board->filter(fn ($c) => $c->hasTrait($t))->count() * 2 - $board->count());
    $splitting = collect(GuessWhoCharacter::TRAITS)->filter(function ($t) use ($board) {
        $yes = $board->filter(fn ($c) => $c->hasTrait($t))->count();

        return $yes > 0 && $yes < $board->count();
    });

    expect($reply['actor'])->toBe('p2')
        ->and($reply['type'])->toBe('ask')
        ->and($gap($reply['trait_key']))->toBe($splitting->map($gap)->min());

    // The bot's question is answered truthfully against the player's secret.
    expect($reply['answer'])->toBe(GuessWhoCharacter::findOrFail($secret)->hasTrait($reply['trait_key']));
});

it('has the bot submit a winning final guess once one candidate is left', function () {
    $host = guest();
    $code = $this->postJson(GW_URL, ['player_name' => 'Host', 'vs_bot' => true], $host)->json('data.code');

    // Shrink the board to two characters so one bot answer isolates the player's secret.
    $secret = GuessWhoCharacter::where('name', 'Saitama')->firstOrFail();
    $other = GuessWhoCharacter::where('name', 'Rem')->firstOrFail();
    GuessWhoMatch::where('code', $code)->update(['board_ids_json' => [$secret->id, $other->id], 'p2_secret_id' => $other->id]);

    $this->postJson(GW_URL."/{$code}/pick", ['character_id' => $secret->id], $host)->assertOk();

    // Turn 1: bot has 2 candidates, so it asks a splitting trait instead of guessing.
    $this->postJson(GW_URL."/{$code}/ask", ['trait_key' => 'has_sword'], $host)
        ->assertOk()
        ->assertJsonPath('data.status', 'playing')
        ->assertJsonPath('data.history.1.type', 'ask');

    // Turn 2: one candidate left, so the bot guesses and wins.
    $final = $this->postJson(GW_URL."/{$code}/ask", ['trait_key' => 'is_female'], $host)
        ->assertOk()
        ->assertJsonPath('data.status', 'finished')
        ->assertJsonPath('data.winner', 'p2')
        ->assertJsonPath('data.secrets.p1', $secret->id);

    expect(collect($final->json('data.history'))->last())
        ->toMatchArray(['actor' => 'p2', 'type' => 'guess', 'character_id' => $secret->id, 'correct' => true]);
});
