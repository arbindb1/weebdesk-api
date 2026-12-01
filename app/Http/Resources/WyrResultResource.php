<?php

namespace App\Http\Resources;

use App\Models\WyrPrompt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WyrPrompt */
class WyrResultResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $percentA = (int) round($this->votes_a * 100 / max(1, $this->votes_a + $this->votes_b));

        return [
            'percent_a' => $percentA,
            'percent_b' => 100 - $percentA,
        ];
    }
}
