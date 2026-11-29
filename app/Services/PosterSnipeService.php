<?php

namespace App\Services;

use App\Models\Anime;

/**
 * Daily "name the anime from its poster" puzzle. The app obscures the poster
 * and reveals more of it per wrong guess; the title is withheld until finished.
 */
class PosterSnipeService
{
    private const GAME = 'poster-snipe';

    public function __construct(
        private DailyAttemptService $attempts,
        private DailyDropService $drops,
    ) {}

    /** @return array{image_url: ?string, attempts_used: int, solved: bool, anime: ?Anime} */
    public function show(string $guestUuid): array
    {
        $attempt = $this->attempt($guestUuid);

        return $this->state($attempt, Anime::query()->findOrFail($attempt['target_id']));
    }

    /** @return array{image_url: ?string, attempts_used: int, solved: bool, anime: ?Anime} */
    public function guess(string $guestUuid, string $guess): array
    {
        $attempt = $this->attempt($guestUuid);
        $anime = Anime::query()->findOrFail($attempt['target_id']);

        // Same title matching as Daily Drop: romaji or English, ignoring punctuation.
        $attempt = $this->attempts->record($attempt, $this->drops->guess($anime, $guess));

        return $this->state($attempt, $anime);
    }

    /** @return array{id: int, target_id: int, attempts_used: int, solved: bool} */
    private function attempt(string $guestUuid): array
    {
        return $this->attempts->today(self::GAME, $guestUuid, fn (string $date) => $this->attempts->pickId(
            Anime::query()->where('is_top', true)->whereNotNull('image_url'),
            self::GAME,
            $date,
        ));
    }

    /**
     * @param  array{id: int, target_id: int, attempts_used: int, solved: bool}  $attempt
     * @return array{image_url: ?string, attempts_used: int, solved: bool, anime: ?Anime}
     */
    private function state(array $attempt, Anime $anime): array
    {
        return [
            'image_url' => $anime->image_url,
            'attempts_used' => $attempt['attempts_used'],
            'solved' => $attempt['solved'],
            'anime' => $this->attempts->isFinished($attempt) ? $anime : null,
        ];
    }
}
