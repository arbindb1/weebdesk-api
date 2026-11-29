<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps ['left' => Anime, 'right' => Anime]; both sides hidden until voted on. */
class ArenaMatchupResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'left' => new AnimeResource($this->resource['left']),
            'right' => new AnimeResource($this->resource['right']),
        ];
    }
}
