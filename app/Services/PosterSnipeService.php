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
    public const NO_IMAGE_PATTERNS = ['%questionmark%', '%qm_50%', '%apple-touch-icon%', '%/cover/%/default.jpg'];

    public function __construct(
        private DailyAttemptService $attempts,
        private DailyDropService $drops,
        private PosterSnipeHintService $hints,
        private AnimeFranchiseService $franchises,
    ) {}

    /**
     * @param  list<int>  $exclude  anime ids the player has seen (practice rounds only)
     * @return array<string, mixed>
     */
    public function show(string $guestUuid, int $round = 0, array $exclude = []): array
    {
        $attempt = $this->attempt($guestUuid, $round, $exclude);

        return $this->state($attempt, Anime::query()->findOrFail($attempt['target_id']), $round);
    }

    /**
     * @param  list<int>  $exclude
     * @return array<string, mixed>
     */
    public function guess(string $guestUuid, string $guess, int $round = 0, array $exclude = []): array
    {
        $attempt = $this->attempt($guestUuid, $round, $exclude);
        $anime = Anime::query()->findOrFail($attempt['target_id']);

        // Its own romaji, English or alias title, or the series it is a season or movie of.
        $correct = $this->drops->guess($anime, $guess)
            || $this->isAlias($anime, $guess)
            || $this->franchises->sameFranchise($anime, $guess);
        $attempt = $this->attempts->record($attempt, $correct);

        return ['correct' => $correct] + $this->state($attempt, $anime, $round);
    }

    private function isAlias(Anime $anime, string $guess): bool
    {
        $wanted = $this->franchises->key($guess);
        $names = [...($anime->aliases ?? []), ...$this->franchises->abbreviations($anime)];

        return $wanted !== '' && in_array($wanted, array_map($this->franchises->key(...), $names), true);
    }

    /**
     * Burns one attempt without a guess, unlocking the next hint.
     *
     * @param  list<int>  $exclude
     * @return array<string, mixed>
     */
    public function skip(string $guestUuid, int $round = 0, array $exclude = []): array
    {
        $attempt = $this->attempt($guestUuid, $round, $exclude);
        $anime = Anime::query()->findOrFail($attempt['target_id']);
        $attempt = $this->attempts->record($attempt, false);

        return ['correct' => false] + $this->state($attempt, $anime, $round);
    }

    /**
     * @param  list<int>  $exclude
     * @return array{id: int, target_id: int, attempts_used: int, solved: bool}
     */
    private function attempt(string $guestUuid, int $round, array $exclude = []): array
    {
        $game = $round > 0 ? self::GAME.":{$round}" : self::GAME;

        return $this->attempts->today($game, $guestUuid, function (string $date) use ($game, $round, $guestUuid, $exclude) {
            // Practice rounds are endless: any popular anime with a poster, a different one per
            // guest, skipping what they have seen. The daily puzzle is the same for everyone.
            if ($round > 0) {
                return $this->attempts->pickId($this->endlessPool($exclude), "{$game}:{$guestUuid}", $date);
            }

            $top = $this->withPoster()->where('is_top', true);

            // Any synced poster beats an empty puzzle when nothing is flagged as top.
            return $this->attempts->pickId($top->exists() ? $top : $this->withPoster(), $game, $date);
        });
    }

    /**
     * The most popular anime with a poster, minus what the player has seen. Once they
     * have seen the whole pool it opens up again instead of running dry.
     *
     * @param  list<int>  $exclude
     * @return Builder<Anime>
     */
    private function endlessPool(array $exclude): Builder
    {
        $ids = $this->withPoster()
            ->whereNotNull('popularity')->where('popularity', '>', 0)
            ->orderBy('popularity')->orderBy('id')
            ->limit(ArcadeDeckService::POPULAR_POOL)
            ->pluck('id');

        $pool = $ids->isEmpty() ? $this->withPoster() : $this->withPoster()->whereIn('id', $ids);

        $fresh = (clone $pool)->whereNotIn('id', $exclude);

        return $exclude !== [] && $fresh->exists() ? $fresh : $pool;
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
