<?php

namespace App\Http\Resources;

use App\Support\AnimeTitles;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps the state array built by PosterSnipeService. `answer` is what the app reads. */
class PosterSnipeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $anime = $this->resource['anime'];
        $answer = null;

        // Poster Snipe names the answer in English; the romaji stays in title_romaji.
        if ($anime !== null) {
            $display = AnimeTitles::display($anime);
            $answer = [...(new AnimeResource($anime))->toArray($request), 'title' => $display, 'display_title' => $display];
        }

        return [
            'id' => $this->resource['id'],
            'number' => $this->resource['number'],
            'finished' => $this->resource['finished'],
            'correct' => $this->resource['correct'] ?? null,
            'answer' => $answer,
            'image_url' => $this->resource['image_url'],
            'attempts_used' => $this->resource['attempts_used'],
            'solved' => $this->resource['solved'],
            'unlocked_hints' => $this->resource['unlocked_hints'],
            'anime' => $answer,
        ];
    }
}
