<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps the result array from ArenaService::nextRound(). */
class ArenaRoundResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if (isset($this->resource['champion'])) {
            return ['champion' => new AnimeResource($this->resource['champion'])];
        }

        return [
            'pairs' => ArenaMatchupResource::collection($this->resource['pairs']),
        ];
    }
}
