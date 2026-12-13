<?php

/*
 * Pass & Play: Pass the Bomb prompts.
 */

use App\Models\PassTheBombPrompt;
use Database\Seeders\PassTheBombPromptSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const BOMB_PROMPTS = '/api/v1/pass-and-play/bomb/prompts';

beforeEach(fn () => $this->seed(PassTheBombPromptSeeder::class));

test('the default fetch returns 40 prompts in the expected shape', function () {
    $this->getJson(BOMB_PROMPTS, guest())
        ->assertOk()
        ->assertJsonCount(40, 'data')
        ->assertJsonStructure([
            'data' => ['*' => ['id', 'prompt', 'category', 'difficulty']],
            'meta' => ['total', 'category', 'difficulty', 'available_categories'],
        ])
        ->assertJsonPath('meta.total', 40)
        ->assertJsonPath('meta.category', 'all')
        ->assertJsonPath('meta.available_categories', PassTheBombPrompt::CATEGORIES);
});

test('it filters by category and difficulty and skips inactive prompts', function () {
    PassTheBombPrompt::query()->where(['category' => 'shonen', 'difficulty' => 'easy'])->firstOrFail()
        ->update(['is_active' => false]);

    $data = $this->getJson(BOMB_PROMPTS.'?category=shonen&difficulty=easy', guest())
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->json('data');

    expect(array_unique(array_column($data, 'category')))->toBe(['shonen'])
        ->and(array_unique(array_column($data, 'difficulty')))->toBe(['easy']);
});

test('it rejects invalid query values', function (string $query, string $field) {
    $this->getJson(BOMB_PROMPTS.$query, guest())->assertUnprocessable()->assertJsonValidationErrorFor($field);
})->with([
    'unknown category' => ['?category=mecha', 'category'],
    'unknown difficulty' => ['?difficulty=brutal', 'difficulty'],
    'count too low' => ['?count=4', 'count'],
    'count too high' => ['?count=101', 'count'],
]);
