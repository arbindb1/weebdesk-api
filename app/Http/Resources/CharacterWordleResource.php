<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps ['attempts_used' => int, 'solved' => bool, 'result' => ?array, 'character' => ?Character]. */
class CharacterWordleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'attempts_used' => $this->resource['attempts_used'],
            'solved' => $this->resource['solved'],
            'result' => $this->resource['result'],
            'character' => $this->resource['character'] ? new CharacterResource($this->resource['character']) : null,
        ];
    }
}
