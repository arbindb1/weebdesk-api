<?php

namespace App\Http\Resources;

use App\Services\DailyDropService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps ['attempt' => DailyDropAttempt, 'clue' => array, 'finished' => bool, 'correct' => ?bool]. */
class DailyDropResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $attempt = $this->resource['attempt'];
        $finished = $this->resource['finished'];

        return [
            'date' => $attempt->drop_date->toDateString(),
            'guesses_used' => $attempt->guesses_used,
            'max_guesses' => config('daily_drop.max_guesses'),
            'solved' => $attempt->solved,
            'finished' => $finished,
            'correct' => $this->resource['correct'] ?? null,
            'clue' => $this->resource['clue'],
            'media' => app(DailyDropService::class)->media($attempt->anime, $attempt->guesses_used),
            'anime' => $this->when($finished, fn () => new AnimeResource($attempt->anime)),
        ];
    }
}
