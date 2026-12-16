<?php

use App\Models\LeagueGroup;
use App\Models\LeagueParticipant;
use App\Models\LeagueSeason;
use App\Models\PlayerProgression;
use App\Services\LeagueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(fn () => Carbon::setTestNow('2026-12-16 12:00:00'));
afterEach(fn () => Carbon::setTestNow());

const CURRENT_LEAGUE = '/api/v1/leagues/current';

/** Seat $count players of one tier; XP descends with the index. */
function seatPlayers(int $count, int $tier = 1): array
{
    $leagues = app(LeagueService::class);

    return collect(range(1, $count))->map(function (int $i) use ($leagues, $tier, $count) {
        $player = PlayerProgression::create(['guest_uuid' => (string) Str::uuid(), 'league_tier' => $tier])->refresh();
        $leagues->addWeeklyXp($player, ($count - $i + 1) * 100);

        return $player;
    })->all();
}

test('current enrolls a new player into a bronze cohort and returns the contract', function () {
    $this->getJson(CURRENT_LEAGUE)->assertStatus(400);

    $headers = guest();
    $this->getJson(CURRENT_LEAGUE, $headers)
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'season' => ['week_key', 'starts_at', 'ends_at', 'seconds_remaining'],
            'tier' => ['level', 'key', 'name'],
            'my_standing' => ['rank', 'weekly_xp', 'zone', 'total_members'],
            'zones' => ['promotion_cutoff_rank', 'demotion_start_rank'],
            'leaderboard' => [['rank', 'display_name', 'rank_tier', 'level', 'weekly_xp', 'zone', 'is_me']],
            'unclaimed_result',
        ]])
        ->assertJsonPath('data.season.week_key', '2026-W51')
        ->assertJsonPath('data.season.starts_at', '2026-12-14T00:00:00Z')
        ->assertJsonPath('data.season.ends_at', '2026-12-20T23:59:59Z')
        ->assertJsonPath('data.tier.name', 'Bronze Guild')
        ->assertJsonPath('data.my_standing.zone', 'safe')
        ->assertJsonPath('data.unclaimed_result', null)
        ->assertDontSee($headers['X-Guest-UUID']);

    $this->getJson(CURRENT_LEAGUE, $headers)->assertOk()->assertJsonPath('data.my_standing.total_members', 1);
    expect(LeagueParticipant::count())->toBe(1);
});

test('a recorded match adds weekly xp once per idempotency key', function () {
    $headers = guest();
    $payload = ['source' => 'poster_snipe', 'won' => true, 'score' => 2000, 'rounds_played' => 10, 'idempotency_key' => 'm-1'];

    $xp = $this->postJson('/api/v1/progression/record-match', $payload, $headers)->assertOk()->json('data.awarded.xp');
    $this->postJson('/api/v1/progression/record-match', $payload, $headers)->assertJsonPath('data.duplicate', true);

    $this->getJson(CURRENT_LEAGUE, $headers)
        ->assertJsonPath('data.my_standing.weekly_xp', $xp)
        ->assertJsonPath('data.leaderboard.0.weekly_xp', $xp);
});

test('the 31st player of a tier opens a second cohort', function () {
    seatPlayers(31);

    expect(LeagueGroup::orderBy('id')->pluck('member_count')->all())->toBe([30, 1]);
});

test('zones depend on cohort size and tier', function () {
    $leagues = app(LeagueService::class);

    expect($leagues->zones(1, 4))->toBe(['promotion_cutoff_rank' => 2, 'demotion_start_rank' => null])
        ->and($leagues->zones(2, 9))->toBe(['promotion_cutoff_rank' => 5, 'demotion_start_rank' => null])
        ->and($leagues->zones(2, 12))->toBe(['promotion_cutoff_rank' => 5, 'demotion_start_rank' => 8])
        ->and($leagues->zones(6, 12))->toBe(['promotion_cutoff_rank' => null, 'demotion_start_rank' => 8]);
});

test('settlement promotes, demotes and pays once', function () {
    $players = seatPlayers(12, tier: 2);

    Carbon::setTestNow('2026-12-21 00:30:00');
    $this->artisan('leagues:settle-week')->expectsOutputToContain('Settled 1 season(s), 1 group(s).')->assertSuccessful();
    $this->artisan('leagues:settle-week')->expectsOutputToContain('Settled 0 season(s), 0 group(s).')->assertSuccessful();

    expect(LeagueSeason::first()->status)->toBe('settled')
        ->and(collect($players)->map(fn ($p) => $p->fresh()->league_tier)->all())
        ->toBe([3, 3, 3, 3, 3, 2, 2, 1, 1, 1, 1, 1])
        ->and(LeagueParticipant::orderBy('final_rank')->pluck('reward_coins')->all())
        ->toBe([200, 150, 100, 50, 50, 25, 25, 0, 0, 0, 0, 0]);

    $headers = ['X-Guest-UUID' => $players[0]->guest_uuid];
    $this->getJson(CURRENT_LEAGUE, $headers)
        ->assertJsonPath('data.tier.level', 3)
        ->assertJsonPath('data.unclaimed_result.week_key', '2026-W51')
        ->assertJsonPath('data.unclaimed_result.previous_tier', 2)
        ->assertJsonPath('data.unclaimed_result.new_tier', 3)
        ->assertJsonPath('data.unclaimed_result.reward_coins', 200);

    $coins = $players[0]->fresh()->coins;
    $this->postJson('/api/v1/leagues/claim-reward', [], $headers)
        ->assertJsonPath('data.claimed', true)
        ->assertJsonPath('data.coins', $coins + 200)
        ->assertJsonPath('data.league_tier', 3);
    $this->postJson('/api/v1/leagues/claim-reward', [], $headers)->assertJsonPath('data.claimed', false);
    expect($players[0]->fresh()->coins)->toBe($coins + 200);

    $this->getJson('/api/v1/leagues/history', $headers)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.final_rank', 1)
        ->assertJsonPath('data.0.claimed', true);
});

test('a player returning before the hourly run is seated in their new tier', function () {
    $player = seatPlayers(1)[0];

    Carbon::setTestNow('2026-12-21 00:05:00');
    $this->getJson(CURRENT_LEAGUE, ['X-Guest-UUID' => $player->guest_uuid])
        ->assertJsonPath('data.season.week_key', '2026-W52')
        ->assertJsonPath('data.tier.level', 2);

    $this->artisan('leagues:settle-week')->expectsOutputToContain('Settled 1 season(s), 0 group(s).')->assertSuccessful();
    expect($player->fresh()->league_tier)->toBe(2);
});

test('an empty week earns no coins', function () {
    $this->getJson(CURRENT_LEAGUE, guest())->assertOk();

    Carbon::setTestNow('2026-12-21 01:00:00');
    $this->artisan('leagues:settle-week')->assertSuccessful();

    expect(LeagueParticipant::first()->only('outcome', 'reward_coins'))->toBe(['outcome' => 'stayed', 'reward_coins' => 0]);
});
