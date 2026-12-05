<?php

namespace App\Services;

use App\Models\Anime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Daily "name the anime from its poster" puzzle. The app obscures the poster
 * and reveals more of it per wrong guess; the title is withheld until finished.
 */
class PosterSnipeService
{
    private const GAME = 'poster-snipe';

    /** MyAnimeList and AniList URLs served when a show has no poster. */
    private const NO_IMAGE_PATTERNS = ['%questionmark%', '%qm_50%', '%apple-touch-icon%', '%/cover/%/default.jpg'];

    public function __construct(
        private DailyAttemptService $attempts,
        private DailyDropService $drops,
        private PosterSnipeHintService $hints,
    ) {}

    /** @return array<string, mixed> */
    public function show(string $guestUuid, int $round = 0): array
    {
        $attempt = $this->attempt($guestUuid, $round);

        return $this->state($attempt, Anime::query()->findOrFail($attempt['target_id']), $round);
    }

    /** @return array<string, mixed> */
    public function guess(string $guestUuid, string $guess, int $round = 0): array
    {
        $attempt = $this->attempt($guestUuid, $round);
        $anime = Anime::query()->findOrFail($attempt['target_id']);

        // Same title matching as Daily Drop: romaji or English, ignoring punctuation.
        $correct = $this->drops->guess($anime, $guess);
        $attempt = $this->attempts->record($attempt, $correct);

        return ['correct' => $correct] + $this->state($attempt, $anime, $round);
    }

    /**
     * Burns one attempt without a guess, unlocking the next hint.
     *
     * @return array<string, mixed>
     */
    public function skip(string $guestUuid, int $round = 0): array
    {
        $attempt = $this->attempt($guestUuid, $round);
        $anime = Anime::query()->findOrFail($attempt['target_id']);
        $attempt = $this->attempts->record($attempt, false);

        return ['correct' => false] + $this->state($attempt, $anime, $round);
    }

    /** @return array{id: int, target_id: int, attempts_used: int, solved: bool} */
    private function attempt(string $guestUuid, int $round): array
    {
        $game = $round > 0 ? self::GAME.":{$round}" : self::GAME;

        return $this->attempts->today($game, $guestUuid, function (string $date) use ($game) {
            $top = $this->withPoster()->where('is_top', true);

            // Any synced poster beats an empty puzzle when nothing is flagged as top.
            return $this->attempts->pickId($top->exists() ? $top : $this->withPoster(), $game, $date);
        });
    }

    /**
     * Anime with real poster art, not a blank or a source's "no image" stand-in.
     *
     * @return Builder<Anime>
     */
    private function withPoster(): Builder
    {
        $query = Anime::query()->whereNotNull('image_url')->where('image_url', '!=', '');

        foreach (self::NO_IMAGE_PATTERNS as $pattern) {
            $query->where('image_url', 'not like', $pattern);
        }

        return $query;
    }

    /**
     * @param  array{id: int, target_id: int, attempts_used: int, solved: bool}  $attempt
     * @return array<string, mixed>
     */
    private function state(array $attempt, Anime $anime, int $round): array
    {
        $today = Carbon::today();

        return [
            'id' => $today->toDateString().($round > 0 ? ":{$round}" : ''),
            'number' => $this->drops->puzzleNumber($today),
            'finished' => $this->attempts->isFinished($attempt),
            'image_url' => $anime->image_url,
            'attempts_used' => $attempt['attempts_used'],
            'solved' => $attempt['solved'],
            'unlocked_hints' => $this->hints->unlocked($anime, $attempt['attempts_used']),
            'anime' => $this->attempts->isFinished($attempt) ? $anime : null,
        ];
    }
}
