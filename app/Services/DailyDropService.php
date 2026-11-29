<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\DailyDropAttempt;
use Closure;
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

    /**
     * R2 media clues. Every key is always present; locked or missing assets are null.
     * Reads only our own database and config, never R2 itself.
     *
     * @return array{audio_1s: ?string, audio_2s: ?string, audio_4s: ?string, frame_url: ?string, silhouette_url: ?string}
     */
    public function media(Anime $anime, int $guessesUsed): array
    {
        $url = fn (string $clue, Closure $key): ?string => $guessesUsed >= config("daily_drop.media_unlocks.{$clue}")
            ? $this->r2Url($key())
            : null;

        return [
            'audio_1s' => $url('audio_1s', fn () => $anime->r2_audio_1s),
            'audio_2s' => $url('audio_2s', fn () => $anime->r2_audio_2s),
            'audio_4s' => $url('audio_4s', fn () => $anime->r2_audio_4s),
            'frame_url' => $url('frame_url', fn () => $anime->r2_frame_url),
            'silhouette_url' => $url('silhouette_url', fn () => $this->silhouetteKey($anime)),
        ];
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

    /** The most favorited character of the anime that has a silhouette. */
    private function silhouetteKey(Anime $anime): ?string
    {
        return $anime->characters()
            ->whereNotNull('r2_silhouette_url')
            ->orderByDesc('favorites')
            ->orderBy('id')
            ->first()
            ?->r2_silhouette_url;
    }

    private function r2Url(?string $key): ?string
    {
        $base = config('filesystems.disks.r2.url');

        if (blank($base) || blank($key)) {
            return null;
        }

        return rtrim($base, '/').'/'.ltrim($key, '/');
    }

    private function titlePattern(string $title): string
    {
        return preg_replace('/[a-zA-Z0-9]/', '_', $title);
    }
}
