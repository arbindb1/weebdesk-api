<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps the result array from ArenaService::vote(). */
class ArenaResultResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $stat = $this->resource['stat'];

        return [
            'correct' => $this->resource['correct'],
            'stat' => $stat,
            'winner_id' => $this->resource['winner']->id,
            'left' => new ClashAnimeResource($this->resource['left'], $stat),
            'right' => new ClashAnimeResource($this->resource['right'], $stat),
        ];
    }
}
