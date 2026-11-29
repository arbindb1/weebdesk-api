<?php

namespace App\Http\Resources;

use App\Services\DailyDropService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps ['attempt' => DailyDropAttempt, 'correct' => ?bool].
 * Shape matches the app's DailyDropPuzzle / GuessResult parsers.
 */
class DailyDropResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $drops = app(DailyDropService::class);
        $attempt = $this->resource['attempt'];
        $anime = $attempt->anime;
        $finished = $drops->isFinished($attempt);

        return [
            'id' => $attempt->drop_date->toDateString(),
            'number' => $drops->puzzleNumber($attempt->drop_date),
            'clips' => $drops->clips($anime, $attempt),
            'clues' => $drops->clues($anime),
            'max_guesses' => $drops->maxGuesses($anime),
            'guesses_used' => $attempt->guesses_used,
            'solved' => $attempt->solved,
            'finished' => $finished,
            'correct' => $this->resource['correct'] ?? null,
            'answer' => $finished ? new AnimeResource($anime) : null,
        ];
    }
}
