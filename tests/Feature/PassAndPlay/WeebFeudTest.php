<?php

/*
 * Pass & Play: Weeb Feud survey boards.
 */

use App\Models\WeebFeudQuestion;
use Database\Seeders\WeebFeudQuestionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const FEUD_QUESTIONS = '/api/v1/pass-and-play/weeb-feud/questions';

beforeEach(fn () => $this->seed(WeebFeudQuestionSeeder::class));

test('the default fetch returns 10 boards in the expected shape', function () {
    $this->getJson(FEUD_QUESTIONS, guest())
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonStructure([
            'data' => ['*' => ['id', 'prompt', 'category', 'difficulty', 'answers' => ['*' => ['rank', 'label', 'points', 'aliases']]]],
            'meta' => ['total', 'category', 'difficulty', 'available_categories'],
        ])
        ->assertJsonPath('meta.total', 10)
        ->assertJsonPath('meta.category', 'all')
        ->assertJsonPath('meta.difficulty', 'all')
        ->assertJsonPath('meta.available_categories', WeebFeudQuestion::CATEGORIES);
});

test('every seeded board has six ranked answers worth 90 to 100 points', function () {
    $this->seed(WeebFeudQuestionSeeder::class);

    $boards = $this->getJson(FEUD_QUESTIONS.'?count=30', guest())->assertOk()->json('data');

    expect($boards)->toHaveCount(30)
        ->and(WeebFeudQuestion::count())->toBe(30);

    foreach ($boards as $board) {
        $points = array_column($board['answers'], 'points');
        $descending = $points;
        rsort($descending);

        expect(array_column($board['answers'], 'rank'))->toBe([1, 2, 3, 4, 5, 6])
            ->and($points)->toBe($descending)
            ->and(array_sum($points))->toBeGreaterThanOrEqual(90)->toBeLessThanOrEqual(100);

        foreach ($board['answers'] as $answer) {
            expect(count($answer['aliases']))->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(3)
                ->and($answer['aliases'])->toBe(array_map('mb_strtolower', $answer['aliases']));
        }
    }
});

test('it filters by category and difficulty and skips inactive boards', function () {
    WeebFeudQuestion::query()->where(['category' => 'shonen', 'difficulty' => 'easy'])->firstOrFail()
        ->update(['is_active' => false]);

    $data = $this->getJson(FEUD_QUESTIONS.'?category=shonen&difficulty=easy', guest())
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->json('data');

    expect(array_unique(array_column($data, 'category')))->toBe(['shonen'])
        ->and(array_unique(array_column($data, 'difficulty')))->toBe(['easy']);
});

test('it rejects invalid query values', function (string $query, string $field) {
    $this->getJson(FEUD_QUESTIONS.$query, guest())->assertUnprocessable()->assertJsonValidationErrorFor($field);
})->with([
    'unknown category' => ['?category=mecha', 'category'],
    'unknown difficulty' => ['?difficulty=brutal', 'difficulty'],
    'count too low' => ['?count=2', 'count'],
    'count too high' => ['?count=31', 'count'],
]);
