<?php

namespace App\Http\Resources;

use App\Models\Character;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps ['id' => int, 'title' => string, 'characters' => list<Character>]. */
class KbcTrioResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'title' => $this->resource['title'],
            'characters' => array_map(fn (Character $character): array => [
                'id' => $character->id,
                'name' => $character->name,
                'anime' => (string) $character->anime?->title,
                'image_url' => $character->image_url,
            ], $this->resource['characters']),
        ];
    }
}
