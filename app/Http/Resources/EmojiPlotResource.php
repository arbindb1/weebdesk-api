<?php

namespace App\Http\Resources;

use App\Support\AnimeTitles;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps the state array built by EmojiPlotService. */
class EmojiPlotResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $anime = $this->resource['anime'];

        return [
            'id' => $this->resource['id'],
            'number' => $this->resource['number'],
            'slots' => $this->resource['slots'],
            'correct' => $this->resource['correct'] ?? null,
            'answer' => $anime ? ['title' => $anime->title, ...AnimeTitles::for($anime), 'poster_url' => $anime->image_url] : null,
            'drop_date' => $this->resource['drop_date'],
            'emojis' => $this->resource['emojis'],
            'attempts_used' => $this->resource['attempts_used'],
            'max_attempts' => $this->resource['max_attempts'],
            'solved' => $this->resource['solved'],
            'finished' => $this->resource['finished'],
            'anime' => $this->resource['anime'] ? new AnimeResource($this->resource['anime']) : null,
        ];
    }
}
