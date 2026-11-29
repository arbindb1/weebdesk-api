<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\DailyDropAttempt;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * Daily "name the opening" puzzle.
 *
 * The app receives every clip and clue up front and reveals them locally, one
 * per wrong guess. The title is never sent until the attempt is finished.
 */
class DailyDropService
{
    /** Clip lengths cut from a full opening-theme file, in milliseconds. */
    public const CLIP_LENGTHS_MS = [1000, 2000, 4000];

    /**
     * Deterministic pick so every guest gets the same anime on a given date.
     * Prefers anime with opening audio as soon as any exist.
     */
    public function animeForDate(Carbon $date): Anime
    {
        $pool = Anime::query()->where(config('daily_drop.pool'), true);

        if ((clone $pool)->whereNotNull('theme_audio_url')->exists()) {
            $pool->whereNotNull('theme_audio_url');
        }

        $ids = $pool->orderBy('id')->pluck('id');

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
        return $attempt->solved || $attempt->guesses_used >= $this->maxGuesses($attempt->anime);
    }

    public function maxGuesses(Anime $anime): int
    {
        return count($this->clips($anime)) + count($this->clues($anime));
    }

    /** Public puzzle number: 1 on the launch date. */
    public function puzzleNumber(CarbonInterface $date): int
    {
        $launch = Carbon::parse(config('daily_drop.launch_date'))->startOfDay();

        return max(1, (int) $launch->diffInDays($date->copy()->startOfDay()) + 1);
    }

    /**
     * Audio clips, shortest first. A full theme file is reused at each length;
     * the app stops playback at duration_ms.
     *
     * Theme files are served through a signed redirect for [$attempt]: their
     * filenames contain the anime title.
     *
     * @return list<array{url: string, duration_ms: int}>
     */
    public function clips(Anime $anime, ?DailyDropAttempt $attempt = null): array
    {
        if (filled($anime->theme_audio_url)) {
            $url = $attempt
                ? URL::temporarySignedRoute('daily-drop.audio', now()->addDay(), ['attempt' => $attempt->id])
                : '';

            return array_map(
                fn (int $ms) => ['url' => $url, 'duration_ms' => $ms],
                self::CLIP_LENGTHS_MS,
            );
        }

        $r2 = array_filter([
            1000 => $this->r2Url($anime->r2_audio_1s),
            2000 => $this->r2Url($anime->r2_audio_2s),
            4000 => $this->r2Url($anime->r2_audio_4s),
        ]);

        return array_values(array_map(
            fn (string $url, int $ms) => ['url' => $url, 'duration_ms' => $ms],
            $r2,
            array_keys($r2),
        ));
    }

    /**
     * Hints revealed after the clips, weakest first. Missing data is skipped.
     * With audio, only the three strongest hints are kept so a puzzle stays
     * at six guesses.
     *
     * @return list<array<string, mixed>>
     */
    public function clues(Anime $anime): array
    {
        $format = collect([$anime->type, $anime->episodes ? "{$anime->episodes} eps" : null])->filter()->implode(' · ');
        $aired = collect([$anime->season ? ucfirst($anime->season) : null, $anime->year])->filter()->implode(' ');
        $score = $anime->score ? floor($anime->score * 2) / 2 : null;
        $hero = $anime->characters()->orderByDesc('favorites')->orderBy('id')->value('name');
        $frame = $this->r2Url($anime->r2_frame_url) ?? $anime->image_url;

        $text = fn (string $label, string $value) => ['type' => 'metadata', 'label' => $label, 'value' => $value, 'image_url' => null, 'zoom' => null];

        $clues = array_filter([
            'format' => $format !== '' ? $text('Format', $format) : null,
            'aired' => $aired !== '' ? $text('Aired', $aired) : null,
            'score' => $score ? $text('Score', sprintf('%.1f – %.1f', $score, $score + 0.5)) : null,
            'title' => $text('Title', $this->titlePattern($anime->title)),
            'hero' => $hero ? $text('Main character', $hero) : null,
            'frame' => $frame ? ['type' => 'zoomed_frame', 'label' => 'Zoomed cover', 'value' => null, 'image_url' => $frame, 'zoom' => 3.0] : null,
        ]);

        if ($this->clips($anime) !== []) {
            unset($clues['aired'], $clues['score'], $clues['hero']);
        }

        return array_values($clues);
    }

    public function guess(Anime $anime, ?string $guess): bool
    {
        $normalize = fn (?string $value) => preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $value));

        $guess = $normalize($guess);

        return $guess !== '' && in_array($guess, [$normalize($anime->title), $normalize($anime->title_english)], true);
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
