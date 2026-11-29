<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps ['left' => Anime, 'right' => Anime]; stats stay hidden until voted on. */
class ArenaMatchupResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'left' => new AnimeSummaryResource($this->resource['left']),
            'right' => new AnimeSummaryResource($this->resource['right']),
        ];
    }
}
