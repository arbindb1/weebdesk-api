<?php

use App\Models\AuctionCharacter;
use App\Models\AuctionMatch;
use App\Services\AuctionMatchService;
use Database\Seeders\AuctionCharacterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const AUCTION_URL = '/api/v1/arcade/squad-auction/rooms';

beforeEach(function () {
    Http::preventStrayRequests();
    $this->seed(AuctionCharacterSeeder::class);
});

/** Creates a human room, joins it, and pins lots to the first 10 characters by id. */
function auctionRoom(): array
{
    $host = guest();
    $rival = guest();

    $code = test()->postJson(AUCTION_URL, ['player_name' => 'Host'], $host)->json('data.code');
    test()->postJson(AUCTION_URL."/{$code}/join", ['player_name' => 'Rival'], $rival)->assertOk();

    $match = AuctionMatch::where('code', $code)->firstOrFail();
    $match->update(['lots_json' => AuctionCharacter::orderBy('id')->limit(10)->pluck('id')->all()]);

    return [$code, $host, $rival, $match];
}

/** @return list<array{character_id: int, paid: int}> */
function squadOf(array $ids): array
{
    return array_map(fn (int $id) => ['character_id' => $id, 'paid' => 0], $ids);
}

function makeFighter(string $name, int $power, int $stat): AuctionCharacter
{
    return AuctionCharacter::create([
        'name' => $name,
        'anime_title' => 'Test',
        'vague_clue' => 'test clue',
        'power_level' => $power,
        'stats' => ['attack' => $stat, 'speed' => $stat, 'iq' => $stat, 'hax' => $stat, 'durability' => $stat],
    ]);
}

it('requires the guest uuid header', function () {
    $this->postJson(AUCTION_URL, ['player_name' => 'Host'])->assertStatus(400);
});

it('creates a waiting room with a fixed shape', function () {
    $response = $this->postJson(AUCTION_URL, ['player_name' => 'Host'], guest());

    $response->assertCreated()
        ->assertExactJsonStructure(['data' => [
            'code', 'status', 'is_bot_match', 'you',
            'players' => [
                'p1' => ['name', 'budget', 'has_bid', 'squad'],
                'p2' => ['name', 'budget', 'has_bid', 'squad'],
            ],
            'lot_count', 'current_lot', 'resolved_lots', 'battle_result',
        ]])
        ->assertJsonPath('data.status', 'waiting')
        ->assertJsonPath('data.you', 'p1')
        ->assertJsonPath('data.players.p2.name', null)
        ->assertJsonPath('data.current_lot', null)
        ->assertJsonPath('data.battle_result', null);

    expect($response->json('data.code'))->toMatch('/^[A-Z0-9]{6}$/');
});

it('lets a second guest join and starts lot 0 with a 15s timer', function () {
    $host = guest();
    $code = $this->postJson(AUCTION_URL, ['player_name' => 'Host'], $host)->json('data.code');

    $this->postJson(AUCTION_URL."/{$code}/join", ['player_name' => 'Host'], $host)->assertStatus(422);

    $response = $this->postJson(AUCTION_URL."/{$code}/join", ['player_name' => 'Rival'], guest())
        ->assertOk()
        ->assertJsonPath('data.status', 'bidding')
        ->assertJsonPath('data.you', 'p2')
        ->assertJsonPath('data.players.p2.name', 'Rival')
        ->assertJsonPath('data.current_lot.index', 0);

    $endsAt = Carbon::parse($response->json('data.current_lot.lot_ends_at'));
    expect(now()->diffInSeconds($endsAt))->toBeGreaterThan(13)->toBeLessThanOrEqual(15);

    $this->postJson(AUCTION_URL."/{$code}/join", ['player_name' => 'Late'], guest())->assertStatus(409);
});

it('only exposes the clue for the active lot and hides the opponent bid', function () {
    [$code, $host, $rival, $match] = auctionRoom();
    $active = AuctionCharacter::findOrFail($match->lots_json[0]);

    $this->postJson(AUCTION_URL."/{$code}/bid", ['amount' => 42], $host)
        ->assertOk()
        ->assertJsonPath('data.current_lot.your_bid', 42);

    $response = $this->getJson(AUCTION_URL."/{$code}", $rival)->assertOk();

    $response->assertExactJsonStructure(['data' => [
        'code', 'status', 'is_bot_match', 'you',
        'players' => ['p1' => ['name', 'budget', 'has_bid', 'squad'], 'p2' => ['name', 'budget', 'has_bid', 'squad']],
        'lot_count',
        'current_lot' => ['index', 'vague_clue', 'lot_ends_at', 'your_bid'],
        'resolved_lots', 'battle_result',
    ]])
        ->assertJsonPath('data.current_lot.vague_clue', $active->vague_clue)
        ->assertJsonPath('data.current_lot.your_bid', null)
        ->assertJsonPath('data.players.p1.has_bid', true)
        ->assertJsonPath('data.players.p2.has_bid', false);

    $body = $response->getContent();
    expect($body)->not->toContain($active->name)
        ->and($body)->not->toContain($active->anime_title)
        ->and($body)->not->toContain('"power_level"')
        ->and($body)->not->toContain('"image_url"');
});

it('awards the lot to the higher bid, deducts it, and reveals the character', function () {
    [$code, $host, $rival, $match] = auctionRoom();
    $won = AuctionCharacter::findOrFail($match->lots_json[0]);

    $this->postJson(AUCTION_URL."/{$code}/bid", ['amount' => 30], $host)->assertOk();
    $this->postJson(AUCTION_URL."/{$code}/bid", ['amount' => 10], $rival)
        ->assertOk()
        ->assertJsonPath('data.players.p1.budget', 70)
        ->assertJsonPath('data.players.p2.budget', 100)
        ->assertJsonPath('data.players.p1.squad.0.paid', 30)
        ->assertJsonPath('data.players.p1.squad.0.character.name', $won->name)
        ->assertJsonPath('data.players.p1.squad.0.character.stats.attack', $won->stats['attack'])
        ->assertJsonPath('data.resolved_lots.0.winner', 'p1')
        ->assertJsonPath('data.current_lot.index', 1)
        ->assertJsonPath('data.players.p1.has_bid', false);
});

it('rejects bids above the remaining budget and double bids', function () {
    [$code, $host] = auctionRoom();
    AuctionMatch::where('code', $code)->update(['p1_budget' => 20]);

    $this->postJson(AUCTION_URL."/{$code}/bid", ['amount' => 21], $host)->assertStatus(422)->assertJsonValidationErrors('amount');
    $this->postJson(AUCTION_URL."/{$code}/bid", ['amount' => -1], $host)->assertStatus(422);
    $this->postJson(AUCTION_URL."/{$code}/bid", ['amount' => 20], $host)->assertOk();
    $this->postJson(AUCTION_URL."/{$code}/bid", ['amount' => 5], $host)->assertStatus(409);
    $this->postJson(AUCTION_URL."/{$code}/bid", ['amount' => 5], guest())->assertStatus(403);
});

it('breaks ties in favour of the player with fewer characters', function () {
    [$code, $host, $rival, $match] = auctionRoom();
    $match->update([
        'current_lot_index' => 1,
        'p1_squad_json' => squadOf([$match->lots_json[0]]),
    ]);

    $this->postJson(AUCTION_URL."/{$code}/bid", ['amount' => 15], $host)->assertOk();
    $this->postJson(AUCTION_URL."/{$code}/bid", ['amount' => 15], $rival)
        ->assertOk()
        ->assertJsonPath('data.resolved_lots.1.winner', 'p2')
        ->assertJsonPath('data.players.p2.budget', 85)
        ->assertJsonPath('data.players.p1.budget', 100);
});

it('resolves an expired lot on poll, treating a missing bid as zero', function () {
    [$code, $host, $rival] = auctionRoom();

    $this->postJson(AUCTION_URL."/{$code}/bid", ['amount' => 5], $rival)->assertOk();
    $this->travel(16)->seconds();

    $this->getJson(AUCTION_URL."/{$code}", $host)
        ->assertOk()
        ->assertJsonPath('data.resolved_lots.0.winner', 'p2')
        ->assertJsonPath('data.players.p2.budget', 95)
        ->assertJsonPath('data.current_lot.index', 1);
});

it('gives remaining lots away for free once a squad is full, then battles', function () {
    [$code, $host, $rival, $match] = auctionRoom();
    $lots = $match->lots_json;
    $match->update([
        'current_lot_index' => 4,
        'p1_squad_json' => squadOf(array_slice($lots, 0, 4)),
        'p1_budget' => 50,
    ]);

    $this->postJson(AUCTION_URL."/{$code}/bid", ['amount' => 10], $host)->assertOk();
    $response = $this->postJson(AUCTION_URL."/{$code}/bid", ['amount' => 0], $rival)
        ->assertOk()
        ->assertJsonPath('data.status', 'battle')
        ->assertJsonPath('data.current_lot', null)
        ->assertJsonPath('data.players.p1.budget', 40)
        ->assertJsonPath('data.players.p2.budget', 100)
        ->assertJsonCount(10, 'data.resolved_lots')
        ->assertJsonCount(5, 'data.players.p2.squad')
        ->assertJsonCount(5, 'data.battle_result.rounds');

    expect(collect($response->json('data.players.p2.squad'))->pluck('paid')->all())->toBe([0, 0, 0, 0, 0])
        ->and($response->json('data.battle_result.match_winner'))->toBeIn(['p1', 'p2', null]);
});

it('resolves the 5v5 battle slot by slot on stats with power level tie-break', function () {
    $p1 = [
        makeFighter('A1', 50, 90), makeFighter('A2', 50, 10), makeFighter('A3', 80, 50),
        makeFighter('A4', 50, 90), makeFighter('A5', 20, 30),
    ];
    $p2 = [
        makeFighter('B1', 50, 10), makeFighter('B2', 50, 90), makeFighter('B3', 60, 50),
        makeFighter('B4', 50, 10), makeFighter('B5', 90, 30),
    ];

    $result = app(AuctionMatchService::class)->battle(
        squadOf(array_map(fn ($c) => $c->id, $p1)),
        squadOf(array_map(fn ($c) => $c->id, $p2)),
    );

    $winners = array_column($result['rounds'], 'winner');

    // Slot 2 and 4 tie on every stat, so power_level decides.
    expect($winners)->toBe(['p1', 'p2', 'p1', 'p1', 'p2'])
        ->and($result['rounds'][0]['stat_wins'])->toBe(['p1' => 5, 'p2' => 0])
        ->and($result['rounds'][2]['stat_winners']['attack'])->toBeNull()
        ->and($result['p1_wins'])->toBe(3)
        ->and($result['p2_wins'])->toBe(2)
        ->and($result['match_winner'])->toBe('p1');
});

it('resolves bot matches immediately after the player bids', function () {
    $host = guest();
    $code = $this->postJson(AUCTION_URL, ['player_name' => 'Solo', 'vs_bot' => true], $host)
        ->assertCreated()
        ->assertJsonPath('data.status', 'bidding')
        ->assertJsonPath('data.is_bot_match', true)
        ->assertJsonPath('data.players.p2.name', AuctionMatchService::BOT_NAME)
        ->json('data.code');

    $this->postJson(AUCTION_URL."/{$code}/join", ['player_name' => 'Intruder'], guest())->assertStatus(409);

    $this->postJson(AUCTION_URL."/{$code}/bid", ['amount' => 100], $host)
        ->assertOk()
        ->assertJsonPath('data.resolved_lots.0.winner', 'p1')
        ->assertJsonPath('data.players.p1.budget', 0)
        ->assertJsonPath('data.current_lot.index', 1);
});
