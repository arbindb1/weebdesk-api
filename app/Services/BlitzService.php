<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\AnimeQuote;
use Illuminate\Support\Collection;

class BlitzService
{
    private const QUESTIONS = 15;

    private const CHOICES = 4;

    /**
     * A shuffled round. Audio questions need an R2 clip; any shortfall is filled with quotes.
     *
     * @return Collection<int, array{type: string, prompt_text: ?string, audio_url: ?string, choices: list<string>, correct_index: int}>
     */
    public function round(string $mode): Collection
    {
        /** @var Collection<int, string> $titles */
        $titles = Anime::query()->pluck('title', 'id');
        $pool = $titles->unique();

        if ($pool->count() < self::CHOICES) {
            return collect();
        }

        $audio = $this->audioPrompts(match ($mode) {
            'audio' => self::QUESTIONS,
            'quotes' => 0,
            default => intdiv(self::QUESTIONS, 2),
        });

        $quotes = AnimeQuote::query()
            ->inRandomOrder()
            ->limit(self::QUESTIONS - $audio->count())
            ->get()
            ->toBase()
            ->map(fn (AnimeQuote $quote) => [
                'anime_id' => (int) $quote->anime_id,
                'type' => 'quote',
                'prompt_text' => (string) $quote->quote,
                'audio_url' => null,
                'speaker' => (string) $quote->speaker,
                'image_url' => $quote->image_url,
            ]);

        return $audio->concat($quotes)
            ->shuffle()
            ->values()
            ->map(function (array $prompt) use ($titles, $pool) {
                $answer = $titles[$prompt['anime_id']];

                $choices = $pool->reject(fn (string $title) => $title === $answer)
                    ->random(self::CHOICES - 1)
                    ->push($answer)
                    ->shuffle()
                    ->values();

                return [
                    'type' => $prompt['type'],
                    'speaker' => $prompt['speaker'] ?? null,
                    'image_url' => $prompt['image_url'] ?? null,
                    'prompt_text' => $prompt['prompt_text'],
                    'audio_url' => $prompt['audio_url'],
                    'choices' => array_values($choices->all()),
                    'correct_index' => (int) $choices->search($answer, true),
                ];
            });
    }

    /** @return Collection<int, array{anime_id: int, type: string, prompt_text: null, audio_url: string}> */
    private function audioPrompts(int $limit): Collection
    {
        $base = (string) config('filesystems.disks.r2.url');

        if ($limit === 0 || $base === '') {
            return collect();
        }

        return Anime::query()
            ->whereNotNull('r2_audio_4s')
            ->where('r2_audio_4s', '!=', '')
            ->inRandomOrder()
            ->limit($limit)
            ->get(['id', 'r2_audio_4s'])
            ->toBase()
            ->map(fn (Anime $anime) => [
                'anime_id' => (int) $anime->id,
                'type' => 'audio',
                'prompt_text' => null,
                'audio_url' => rtrim($base, '/').'/'.ltrim((string) $anime->r2_audio_4s, '/'),
            ]);
    }
}
