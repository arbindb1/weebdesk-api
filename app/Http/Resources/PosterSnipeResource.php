<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps ['image_url' => ?string, 'attempts_used' => int, 'solved' => bool, 'anime' => ?Anime]. */
class PosterSnipeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'image_url' => $this->resource['image_url'],
            'attempts_used' => $this->resource['attempts_used'],
            'solved' => $this->resource['solved'],
            'anime' => $this->resource['anime'] ? new AnimeResource($this->resource['anime']) : null,
        ];
    }
}
