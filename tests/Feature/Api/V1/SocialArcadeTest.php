<?php

/*
 * Public voting modes: Keep, Bench, Cut and Anime Would You Rather.
 */

use App\Models\Character;
use App\Models\KbcTrio;
use App\Models\WyrPrompt;
use Database\Seeders\SocialArcadeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const KBC = '/api/v1/arcade/keep-bench-cut';
const WYR = '/api/v1/arcade/would-you-rather';

beforeEach(function () {
    Http::fake();
    Http::preventStrayRequests();
    $this->seed(SocialArcadeSeeder::class);
    $this->guestHeaders = guest();
});

afterEach(fn () => Http::assertNothingSent());

/** @return array{trio_id: int, keep_id: int, bench_id: int, cut_id: int} */
function ballot(KbcTrio $trio, int $keep = 0, int $bench = 1, int $cut = 2): array
{
    $ids = $trio->character_ids;

    return ['trio_id' => $trio->id, 'keep_id' => $ids[$keep], 'bench_id' => $ids[$bench], 'cut_id' => $ids[$cut]];
}

test('the seeder is repeatable and keeps vote counts', function () {
    WyrPrompt::query()->firstOrFail()->increment('votes_a');
    $trio = KbcTrio::query()->firstOrFail();
    [$first, $second, $third] = $trio->character_ids;
    $trio->recordVote(['keep' => $first, 'bench' => $second, 'cut' => $third]);

    $this->seed(SocialArcadeSeeder::class);

    expect(KbcTrio::count())->toBe(12)
        ->and(WyrPrompt::count())->toBe(20)
        ->and(Character::count())->toBe(36)
        ->and((int) WyrPrompt::sum('votes_a'))->toBe(1)
        ->and($trio->fresh()->keep_counts)->toBe([$first => 1]);
});

test('both modes require a guest uuid', function (string $method, string $url) {
    $this->json($method, $url)->assertStatus(400);
})->with([
    ['GET', KBC],
    ['POST', KBC.'/vote'],
    ['GET', WYR],
    ['POST', WYR.'/vote'],
]);

test('keep bench cut lists hydrated trios without vote counts', function () {
    $rows = $this->getJson(KBC, $this->guestHeaders)->assertOk()->assertJsonCount(10, 'data')->json('data');

    foreach ($rows as $row) {
        expect(array_keys($row))->toBe(['id', 'title', 'characters'])
            ->and(array_keys($row['characters'][0]))->toBe(['id', 'name', 'anime', 'image_url'])
            ->and(array_column($row['characters'], 'id'))->toBe(KbcTrio::findOrFail($row['id'])->character_ids);
    }
});

test('keep bench cut skips a trio with a missing character', function () {
    $trio = KbcTrio::query()->firstOrFail();
    KbcTrio::query()->whereKeyNot($trio->id)->delete();
    Character::query()->whereKey($trio->character_ids[0])->delete();

    $this->getJson(KBC, $this->guestHeaders)->assertOk()->assertExactJson(['data' => []]);
});

test('keep bench cut votes accumulate into per character splits', function () {
    $trio = KbcTrio::query()->firstOrFail();
    [$first, $second, $third] = $trio->character_ids;

    $this->postJson(KBC.'/vote', ballot($trio), $this->guestHeaders)->assertOk();

    $this->postJson(KBC.'/vote', ballot($trio, keep: 0, bench: 2, cut: 1), $this->guestHeaders)
        ->assertOk()
        ->assertExactJson(['data' => [
            'trio_id' => $trio->id,
            'characters' => [
                ['id' => $first, 'keep' => 100, 'bench' => 0, 'cut' => 0],
                ['id' => $second, 'keep' => 0, 'bench' => 50, 'cut' => 50],
                ['id' => $third, 'keep' => 0, 'bench' => 50, 'cut' => 50],
            ],
        ]]);

    expect($trio->fresh()->keep_counts)->toBe([$first => 2]);
});

test('a vote counted from a stale model does not overwrite earlier votes', function () {
    $trio = KbcTrio::query()->firstOrFail();
    $stale = KbcTrio::query()->findOrFail($trio->id);
    [$first, $second, $third] = $trio->character_ids;
    $picks = ['keep' => $first, 'bench' => $second, 'cut' => $third];

    $trio->recordVote($picks);
    $stale->recordVote($picks);

    expect($trio->fresh()->cut_counts)->toBe([$third => 2]);
});

test('keep bench cut rejects invalid ballots', function (Closure $change, string $field) {
    [$trio, $other] = KbcTrio::query()->orderBy('id')->take(2)->get()->all();

    $this->postJson(KBC.'/vote', $change(ballot($trio), $other), $this->guestHeaders)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect($trio->fresh()->keep_counts)->toBe([]);
})->with([
    'unknown trio' => [fn (array $b) => [...$b, 'trio_id' => 999999], 'trio_id'],
    'array trio' => [fn (array $b) => [...$b, 'trio_id' => [$b['trio_id']]], 'trio_id'],
    'outsider' => [fn (array $b, KbcTrio $other) => [...$b, 'keep_id' => $other->character_ids[0]], 'keep_id'],
    'repeated bench' => [fn (array $b) => [...$b, 'bench_id' => $b['keep_id']], 'bench_id'],
    'repeated cut' => [fn (array $b) => [...$b, 'cut_id' => $b['bench_id']], 'cut_id'],
    'missing cut' => [fn (array $b) => array_diff_key($b, ['cut_id' => 0]), 'cut_id'],
]);

test('would you rather returns twenty dilemmas without vote counts', function () {
    WyrPrompt::create(['option_a' => 'Extra A', 'option_b' => 'Extra B']);

    $rows = $this->getJson(WYR, $this->guestHeaders)->assertOk()->assertJsonCount(20, 'data')->json('data');

    expect(array_keys($rows[0]))->toBe(['id', 'option_a', 'option_b', 'category', 'percent_a', 'image_a_url', 'image_b_url'])
        ->and(array_unique(array_column($rows, 'id')))->toHaveCount(20);
});

test('would you rather votes return the split', function () {
    $prompt = WyrPrompt::query()->firstOrFail();
    $vote = fn (string $choice) => $this->postJson(WYR.'/vote', ['prompt_id' => $prompt->id, 'choice' => $choice], $this->guestHeaders)->assertOk();

    $vote('a')->assertExactJson(['data' => ['percent_a' => 100, 'percent_b' => 0]]);
    $vote('b')->assertExactJson(['data' => ['percent_a' => 50, 'percent_b' => 50]]);
    $vote('b')->assertExactJson(['data' => ['percent_a' => 33, 'percent_b' => 67]]);

    expect($prompt->fresh()->only('votes_a', 'votes_b'))->toBe(['votes_a' => 1, 'votes_b' => 2]);
});

test('would you rather rejects invalid votes', function (array $payload, string $field) {
    $payload += ['prompt_id' => WyrPrompt::query()->value('id'), 'choice' => 'a'];

    $this->postJson(WYR.'/vote', $payload, $this->guestHeaders)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect((int) WyrPrompt::sum('votes_a'))->toBe(0);
})->with([
    'unknown prompt' => [['prompt_id' => 999999], 'prompt_id'],
    'bad choice' => [['choice' => 'c'], 'choice'],
]);
