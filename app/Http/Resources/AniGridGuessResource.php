<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps AniGridService::guess(): ['correct' => bool, 'rarity_percent' => ?float, 'board' => array]. */
class AniGridGuessResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'correct' => $this->resource['correct'],
            'rarity_percent' => $this->resource['rarity_percent'],
            'board' => new AniGridBoardResource($this->resource['board']),
        ];
    }
}
