<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps the state array built by EmojiPlotService. */
class EmojiPlotResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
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
