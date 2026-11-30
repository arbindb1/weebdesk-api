<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\EmojiPlotPuzzle;
use Illuminate\Support\Carbon;

/**
 * Daily "name the anime from emojis". Only the revealed emojis are sent, and
 * the anime stays null until the attempt is finished.
 *
 * @phpstan-type Attempt array{id: int, target_id: int, attempts_used: int, solved: bool}
 * @phpstan-type State array{drop_date: string, emojis: list<string>, attempts_used: int, max_attempts: int, solved: bool, finished: bool, anime: ?Anime}
 */
class EmojiPlotService
{
    public const INITIAL_EMOJIS = 3;

    private const GAME = 'emoji-plot';

    public function __construct(
        private DailyAttemptService $attempts,
        private CuratedPuzzleService $puzzles,
        private DailyDropService $drops,
    ) {}

    /** @return State */
    public function show(string $guestUuid): array
    {
        $attempt = $this->attempt($guestUuid);

        return $this->state($attempt, $this->puzzle($attempt));
    }

    /** @return State */
    public function guess(string $guestUuid, string $guess): array
    {
        $attempt = $this->attempt($guestUuid);
        $puzzle = $this->puzzle($attempt);

        // Same title matching as Daily Drop: romaji or English, ignoring punctuation.
        $attempt = $this->attempts->record($attempt, $this->drops->guess($puzzle->anime, $guess));

        return $this->state($attempt, $puzzle);
    }

    /**
     * @param  Attempt  $attempt
     * @return State
     */
    private function state(array $attempt, EmojiPlotPuzzle $puzzle): array
    {
        $finished = $this->attempts->isFinished($attempt);
        $wrong = $attempt['attempts_used'] - (int) $attempt['solved'];

        return [
            'drop_date' => Carbon::today()->toDateString(),
            // array_slice stops at the six stored emojis.
            'emojis' => array_slice($puzzle->emojis, 0, self::INITIAL_EMOJIS + $wrong),
            'attempts_used' => $attempt['attempts_used'],
            'max_attempts' => DailyAttemptService::MAX_GUESSES,
            'solved' => $attempt['solved'],
            'finished' => $finished,
            'anime' => $finished ? $puzzle->anime : null,
        ];
    }

    /** @param  Attempt  $attempt */
    private function puzzle(array $attempt): EmojiPlotPuzzle
    {
        return EmojiPlotPuzzle::query()->with('anime')->findOrFail($attempt['target_id']);
    }

    /** @return Attempt */
    private function attempt(string $guestUuid): array
    {
        // The attempt's target is the puzzle row, not the anime.
        return $this->attempts->today(
            self::GAME,
            $guestUuid,
            fn (string $date) => $this->puzzles->forDate(EmojiPlotPuzzle::query(), $date)->id,
        );
    }
}
