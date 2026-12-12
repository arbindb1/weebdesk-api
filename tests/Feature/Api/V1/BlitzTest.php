<?php

/*
 * 4-Button OP / Quote Blitz.
 */

use App\Models\Anime;
use App\Models\AnimeQuote;
use Database\Seeders\AnimeQuoteSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const BLITZ = '/api/v1/arcade/blitz';

beforeEach(function () {
    Http::fake();
    Http::preventStrayRequests();
    config(['filesystems.disks.r2.url' => 'https://cdn.test']);
    $this->seed(AnimeQuoteSeeder::class);
});

afterEach(fn () => Http::assertNothingSent());

/** Gives the first $count anime a 4s clip. */
function withClips(int $count): void
{
    Anime::query()->orderBy('id')->limit($count)->get()
        ->each(fn (Anime $anime) => $anime->update(['r2_audio_4s' => "audio/{$anime->id}_4s.mp3"]));
}

test('the seeder adds 38 quotes, is repeatable and keeps synced rows', function () {
    Anime::query()->where('mal_id', 1)->update(['title' => 'Synced Title']);

    $this->seed(AnimeQuoteSeeder::class);

    expect(AnimeQuote::count())->toBe(38)
        ->and(Anime::count())->toBe(30)
        ->and(Anime::query()->where('mal_id', 1)->value('title'))->toBe('Synced Title');
});

test('it requires a guest uuid', function () {
    $this->getJson(BLITZ)->assertStatus(400);
});

test('it rejects an unknown mode', function () {
    $this->getJson(BLITZ.'?mode=video', guest())->assertJsonValidationErrorFor('mode');
});

test('every question has four distinct titles with the right answer indexed', function () {
    $questions = $this->getJson(BLITZ.'?mode=quotes', guest())
        ->assertOk()
        ->assertJsonCount(15, 'data')
        ->assertJsonStructure(['data' => ['*' => ['type', 'prompt_text', 'audio_url', 'choices', 'correct_index']]])
        ->json('data');

    $titles = Anime::query()->pluck('title')->all();

    foreach ($questions as $question) {
        $answer = AnimeQuote::query()->where('quote', $question['prompt_text'])->firstOrFail()->anime->title;

        expect(array_keys($question))->toBe(['id', 'type', 'prompt_text', 'quote', 'speaker', 'image_url', 'audio_url', 'choices', 'correct_index'])
            ->and($question['type'])->toBe('quote')
            ->and($question['audio_url'])->toBeNull()
            ->and($question['choices'])->toHaveCount(4)
            ->and(array_unique($question['choices']))->toHaveCount(4)
            ->and(array_diff($question['choices'], $titles))->toBeEmpty()
            ->and($question['choices'][$question['correct_index']])->toBe($answer);
    }

    expect(array_unique(array_column($questions, 'prompt_text')))->toHaveCount(15);
});

test('audio mode serves clips with the matching answer', function () {
    withClips(20);

    $questions = $this->getJson(BLITZ.'?mode=audio', guest())->assertOk()->assertJsonCount(15, 'data')->json('data');

    foreach ($questions as $question) {
        preg_match('#^https://cdn\.test/audio/(\d+)_4s\.mp3$#', $question['audio_url'], $matches);

        expect($question['type'])->toBe('audio')
            ->and($question['prompt_text'])->toBeNull()
            ->and($question['choices'][$question['correct_index']])->toBe(Anime::findOrFail((int) $matches[1])->title);
    }
});

test('each mode mixes types according to the clips available', function (string $query, int $clips, int $audio) {
    withClips($clips);

    $types = $this->getJson(BLITZ.$query, guest())->assertOk()->assertJsonCount(15, 'data')->json('data.*.type');

    expect(array_count_values($types)['audio'] ?? 0)->toBe($audio);
})->with([
    'default is all' => ['', 20, 7],
    'all' => ['?mode=all', 20, 7],
    'quotes ignores clips' => ['?mode=quotes', 20, 0],
    'audio with no clips' => ['?mode=audio', 0, 0],
    'audio with few clips' => ['?mode=audio', 3, 3],
]);

test('it falls back to quotes when r2 is not configured', function () {
    withClips(20);
    config(['filesystems.disks.r2.url' => null]);

    $types = $this->getJson(BLITZ.'?mode=audio', guest())->assertOk()->assertJsonCount(15, 'data')->json('data.*.type');

    expect(array_unique($types))->toBe(['quote']);
});

test('it returns an empty list without enough anime for four choices', function () {
    Anime::query()->whereNotIn('mal_id', [1, 20, 21])->delete();

    $this->getJson(BLITZ, guest())->assertOk()->assertExactJson(['data' => []]);
});
