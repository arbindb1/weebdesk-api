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
 * @phpstan-type State array<string, mixed>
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
    public function show(string $guestUuid, int $round = 0): array
    {
        $attempt = $this->attempt($guestUuid, $round);

        return $this->state($attempt, $this->puzzle($attempt), $round);
    }

    /** @return State */
    public function guess(string $guestUuid, string $guess, int $round = 0): array
    {
        $attempt = $this->attempt($guestUuid, $round);
        $puzzle = $this->puzzle($attempt);

        // Same title matching as Daily Drop: romaji or English, ignoring punctuation.
        $correct = $this->drops->guess($puzzle->anime, $guess);
        $attempt = $this->attempts->record($attempt, $correct);

        return ['correct' => $correct] + $this->state($attempt, $puzzle, $round);
    }

    /**
     * @param  Attempt  $attempt
     * @return State
     */
    private function state(array $attempt, EmojiPlotPuzzle $puzzle, int $round): array
    {
        $finished = $this->attempts->isFinished($attempt);
        $wrong = $attempt['attempts_used'] - (int) $attempt['solved'];

        $today = Carbon::today();

        return [
            'id' => $today->toDateString().($round > 0 ? ":{$round}" : ''),
            'number' => $this->drops->puzzleNumber($today),
            // All six, for the app to reveal locally. Emojis never name the title.
            'slots' => array_values($puzzle->emojis),
            'drop_date' => $today->toDateString(),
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
    private function attempt(string $guestUuid, int $round): array
    {
        // The attempt's target is the puzzle row, not the anime.
        // Practice rounds step through the other curated puzzles.
        return $this->attempts->today(
            $round > 0 ? self::GAME.":{$round}" : self::GAME,
            $guestUuid,
            fn (string $date) => $this->puzzles->forDate(EmojiPlotPuzzle::query(), Carbon::parse($date)->addDays($round)->toDateString())->id,
        );
    }
}
