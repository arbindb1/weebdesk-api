<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps a guest's board: ['guesses_used' => int, 'guesses_left' => int,
 * 'cells' => list<['row', 'col', 'anime' => ?Anime, 'rarity_percent' => ?float]>].
 */
class AniGridBoardResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'guesses_used' => $this->resource['guesses_used'],
            'guesses_left' => $this->resource['guesses_left'],
            'cells' => array_map(fn (array $cell) => [
                'row' => $cell['row'],
                'col' => $cell['col'],
                'anime' => $cell['anime'] ? new AnimeSummaryResource($cell['anime']) : null,
                'rarity_percent' => $cell['rarity_percent'],
            ], $this->resource['cells']),
        ];
    }
}
