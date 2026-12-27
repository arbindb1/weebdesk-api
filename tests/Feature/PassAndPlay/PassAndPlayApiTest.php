<?php

/*
 * Pass & Play Phase 4A: unified party-deck API and casual completion.
 */

use App\Models\Anime;
use App\Models\Character;
use App\Models\MatchRecord;
use App\Models\PlayerProgression;
use App\Support\PassAndPlay\FeudBoardBank;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const PP = '/api/v1/pass-and-play';

function completePayload(array $overrides = []): array
{
    return array_merge([
        'game_type' => 'family_feud',
        'idempotency_key' => 'party-1',
        'players_count' => 4,
        'rounds_played' => 12,
        'duration_seconds' => 600,
        'summary' => ['winner_name' => 'Aki', 'top_score' => 240],
    ], $overrides);
}

test('decks lists metadata for all three modes', function () {
    Anime::factory()->count(3)->create();

    $json = $this->getJson(PP.'/decks', guest())->assertOk()
        ->assertJsonStructure([
            'forehead_charades' => ['decks' => ['*' => ['slug', 'name', 'description', 'card_count']]],
            'pass_the_bomb' => ['packs' => ['*' => ['slug', 'name', 'min_fuse_seconds', 'max_fuse_seconds', 'prompt_count']]],
            'family_feud' => ['board_count', 'fast_money_count', 'categories'],
        ])->json();

    expect(array_column($json['forehead_charades']['decks'], 'slug'))
        ->toBe(['popular_anime', 'shonen_hits', 'anime_characters', 'studios_and_tropes', 'mixed_all'])
        ->and(array_column($json['pass_the_bomb']['packs'], 'slug'))->toBe(['classic', 'hardcore', 'genre_chaos'])
        ->and($json['family_feud']['board_count'])->toBeGreaterThanOrEqual(25);
});

test('forehead charades returns the exact count with unique valid cards, blending catalog rows', function () {
    $anime = Anime::factory()->count(12)->create();
    Character::factory()->count(12)->create(['anime_id' => $anime->first()->id]);

    $cards = $this->getJson(PP.'/forehead-charades/deck?category=mixed_all&count=30', guest())
        ->assertOk()->assertJsonPath('category', 'mixed_all')->assertJsonPath('total', 30)
        ->assertJsonCount(30, 'cards')->assertJsonStructure(['cards' => ['*' => ['id', 'label', 'subtitle', 'hint', 'category_tag', 'image_url']]])
        ->json('cards');

    expect(array_unique(array_column($cards, 'id')))->toHaveCount(30)
        ->and(array_unique(array_map('strtolower', array_column($cards, 'label'))))->toHaveCount(30)
        ->and(collect($cards)->contains(fn ($c) => str_starts_with($c['id'], 's-')))->toBeTrue()
        ->and(collect($cards)->contains(fn ($c) => str_starts_with($c['id'], 'a-') || str_starts_with($c['id'], 'c-')))->toBeTrue();
});

test('forehead charades clamps count and works with an empty catalog', function () {
    $this->getJson(PP.'/forehead-charades/deck?count=1', guest())->assertOk()->assertJsonCount(10, 'cards');
    $this->getJson(PP.'/forehead-charades/deck?count=999&category=studios_and_tropes', guest())
        ->assertOk()->assertJsonPath('total', fn ($n) => $n > 0 && $n <= 40);
    $this->getJson(PP.'/forehead-charades/deck?category=nope', guest())->assertUnprocessable();
});

test('pass the bomb respects pack fuse bounds and never repeats a prompt', function () {
    foreach (['classic' => [12, 28], 'hardcore' => [8, 18], 'genre_chaos' => [10, 22]] as $pack => [$min, $max]) {
        $res = $this->getJson(PP."/pass-the-bomb/prompts?pack={$pack}&count=30", guest())
            ->assertOk()->assertJsonPath('pack', $pack)->assertJsonPath('total', 30)->json();

        $prompts = $res['prompts'];
        expect(array_unique(array_column($prompts, 'id')))->toHaveCount(30)
            ->and(array_unique(array_column($prompts, 'prompt')))->toHaveCount(30);

        foreach ($prompts as $p) {
            expect($p['min_fuse_seconds'])->toBe($min)->and($p['max_fuse_seconds'])->toBe($max)
                ->and($p['example_answers'])->not->toBeEmpty()
                ->and($p)->toHaveKeys(['id', 'prompt', 'difficulty', 'category_tag']);
        }
    }

    expect($this->getJson(PP.'/pass-the-bomb/prompts?count=2', guest())->json('total'))->toBe(8);
});

test('pass the bomb builds genre and studio prompts from catalog rows', function () {
    Anime::factory()->count(4)->create(['genres' => ['Zorkcore'], 'studios' => ['Studio Zork']]);

    $ids = array_column($this->getJson(PP.'/pass-the-bomb/prompts?pack=genre_chaos&count=30', guest())->json('prompts'), 'id');
    $all = collect(range(1, 12))->flatMap(fn () => array_column(
        $this->getJson(PP.'/pass-the-bomb/prompts?pack=genre_chaos&count=30', guest())->json('prompts'), 'id'))->unique();

    expect($all->contains('d-genre-zorkcore'))->toBeTrue()->and($ids)->not->toBeEmpty();
});

test('family feud returns unique ranked boards, escalating multipliers and 5 fast money questions', function () {
    $res = $this->getJson(PP.'/family-feud/boards?rounds=4', guest())->assertOk()
        ->assertJsonPath('total', 4)->assertJsonCount(4, 'boards')->assertJsonCount(5, 'fast_money')->json();

    expect(array_unique(array_column($res['boards'], 'board_id')))->toHaveCount(4)
        ->and(array_column($res['boards'], 'multiplier'))->toBe([1, 1, 2, 3]);

    foreach ($res['boards'] as $board) {
        $answers = $board['answers'];
        expect(count($answers))->toBeBetween(6, 8)
            ->and(array_column($answers, 'rank'))->toBe(range(1, count($answers)))
            ->and(array_sum(array_column($answers, 'points')))->toBe(100)
            ->and(array_column($answers, 'points'))->toBe(collect(array_column($answers, 'points'))->sortDesc()->values()->all());
    }
    foreach ($res['fast_money'] as $q) {
        expect($q['answers'])->toHaveCount(4)->and(array_column($q['answers'], 'rank'))->toBe([1, 2, 3, 4]);
    }

    $this->getJson(PP.'/family-feud/boards?rounds=1&include_fast_money=false', guest())
        ->assertOk()->assertJsonMissingPath('fast_money')->assertJsonCount(1, 'boards');
    $this->getJson(PP.'/family-feud/boards?rounds=99', guest())->assertJsonCount(5, 'boards');
});

test('the curated feud bank is well formed', function () {
    $boards = FeudBoardBank::boards();
    expect($boards)->toHaveCount(count(array_unique(array_column($boards, 'board_id'))));
    foreach ($boards as $b) {
        expect(array_sum(array_column($b['answers'], 'points')))->toBe(100, $b['question']);
    }
});

test('complete awards casual rewards, logs an unranked record, and is idempotent', function () {
    $headers = guest();
    $payload = completePayload();

    $first = $this->postJson(PP.'/complete', $payload, $headers)->assertOk()
        ->assertJsonPath('already_recorded', false)->assertJsonStructure(['match_record_id', 'xp_earned', 'coins_earned'])->json();

    expect($first['xp_earned'])->toBeGreaterThan(0)->and($first['coins_earned'])->toBeGreaterThan(0);

    $p = PlayerProgression::firstOrFail();
    $xp = $p->xp;
    $record = MatchRecord::findOrFail($first['match_record_id']);

    expect($p->elo_rating)->toBe(1000)->and($p->xp)->toBe($first['xp_earned'])
        ->and($record->mode)->toBe('pass_and_play')->and($record->game_type)->toBe('family_feud')
        ->and($record->is_ranked)->toBeFalse()
        ->and($record->metadata['summary']['winner_name'])->toBe('Aki')
        ->and($record->participants()->first()->elo_delta)->toBe(0);

    $second = $this->postJson(PP.'/complete', $payload, $headers)->assertOk()->json();
    expect($second)->toBe(['match_record_id' => $first['match_record_id'], 'xp_earned' => $first['xp_earned'],
        'coins_earned' => $first['coins_earned'], 'already_recorded' => true])
        ->and($p->refresh()->xp)->toBe($xp)->and(MatchRecord::count())->toBe(1);
});

test('complete rewards do not scale with rounds played and validate the payload', function () {
    $a = $this->postJson(PP.'/complete', completePayload(['idempotency_key' => 'a', 'rounds_played' => 1]), guest())->json();
    $b = $this->postJson(PP.'/complete', completePayload(['idempotency_key' => 'b', 'rounds_played' => 30]), guest())->json();
    expect($b['xp_earned'])->toBe($a['xp_earned']);

    $this->postJson(PP.'/complete', completePayload(['game_type' => 'poker']), guest())->assertUnprocessable();
    $this->postJson(PP.'/complete', completePayload(['players_count' => 1]), guest())->assertUnprocessable();
    $this->postJson(PP.'/complete', completePayload(['duration_seconds' => 5]), guest())->assertUnprocessable();
    expect($this->postJson(PP.'/complete', completePayload(), [])->status())->toBeGreaterThanOrEqual(400);
});
