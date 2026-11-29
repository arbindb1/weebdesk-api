<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\DailyDropAttempt;
use Illuminate\Support\Carbon;

class DailyDropService
{
    /** Deterministic pick so every guest gets the same anime on a given date. */
    public function animeForDate(Carbon $date): Anime
    {
        $pool = config('daily_drop.pool');

        $ids = Anime::query()->where($pool, true)->orderBy('id')->pluck('id');

        abort_if($ids->isEmpty(), 503, 'Daily Drop has no anime pool yet.');

        $index = crc32($date->toDateString()) % $ids->count();

        return Anime::query()->whereKey($ids[$index])->firstOrFail();
    }

    public function attemptFor(string $guestUuid, Carbon $date): DailyDropAttempt
    {
        $attempt = DailyDropAttempt::query()
            ->where('guest_uuid', $guestUuid)
            ->whereDate('drop_date', $date)
            ->first();

        return $attempt ?? DailyDropAttempt::create([
            'guest_uuid' => $guestUuid,
            'drop_date' => $date->toDateString(),
            'anime_id' => $this->animeForDate($date)->id,
            'guesses_used' => 0,
            'solved' => false,
        ]);
    }

    public function isFinished(DailyDropAttempt $attempt): bool
    {
        return $attempt->solved || $attempt->guesses_used >= config('daily_drop.max_guesses');
    }

    /**
     * Progressive clues, unlocked one per guess already used.
     *
     * @return array<string, mixed>
     */
    public function clue(Anime $anime, int $guessesUsed): array
    {
        $stages = $this->stages($anime);
        $unlocked = min($guessesUsed, count($stages));

        $clue = [];
        for ($i = 0; $i < $unlocked; $i++) {
            $clue = [...$clue, ...$stages[$i]];
        }

        return $clue;
    }

    public function guess(Anime $anime, string $guess): bool
    {
        $normalize = fn (?string $value) => preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $value));

        $guess = $normalize($guess);

        return $guess !== '' && in_array($guess, [$normalize($anime->title), $normalize($anime->title_english)], true);
    }

    /** @return list<array<string, mixed>> */
    private function stages(Anime $anime): array
    {
        return [
            ['type' => $anime->type],
            ['episodes' => $anime->episodes, 'year' => $anime->year],
            ['score_range' => $anime->score ? floor($anime->score * 2) / 2 : null],
            ['title_pattern' => $this->titlePattern($anime->title)],
            ['image_url' => $anime->image_url],
        ];
    }

    private function titlePattern(string $title): string
    {
        return preg_replace('/[a-zA-Z0-9]/', '_', $title);
    }
}
