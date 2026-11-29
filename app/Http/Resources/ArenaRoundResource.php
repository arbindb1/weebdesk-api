<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps the result array from ArenaService::bracket()/nextRound().
 * Both keys are always present; the unused one is null.
 */
class ArenaRoundResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $champion = $this->resource['champion'] ?? null;
        $pairs = $this->resource['pairs'] ?? null;

        return [
            'champion' => $champion ? new AnimeSummaryResource($champion) : null,
            'pairs' => $pairs !== null ? ArenaMatchupResource::collection($pairs) : null,
        ];
    }
}
