<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps the result array from RedFlagScorer::scan(). */
class RedFlagScanResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $archetype = $this->resource['archetype'];

        return [
            'total' => $this->resource['total'],
            'average' => $this->resource['average'],
            'percentage' => $this->resource['percentage'],
            'archetype' => [
                'title' => $archetype['title'],
                'roast_copy' => $archetype['roast_copy'],
                'badge_color' => $archetype['badge_color'],
            ],
            'results' => array_map(fn (array $r) => [
                'character' => new CharacterResource($r['character']),
                'score' => $r['score'],
                'verdict' => $r['verdict'],
                // Always a JSON object (tag => weight); an empty PHP array would encode as [].
                'flags' => (object) $r['flags'],
            ], $this->resource['results']),
        ];
    }
}
