<?php

namespace App\Http\Resources;

use App\Models\WyrPrompt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WyrPrompt */
class WyrPromptResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'option_a' => $this->option_a,
            'option_b' => $this->option_b,
            'category' => $this->category,
            'percent_a' => (int) round($this->votes_a * 100 / max(1, $this->votes_a + $this->votes_b)),
            'image_a_url' => $this->image_a_url,
            'image_b_url' => $this->image_b_url,
        ];
    }
}
