<?php

namespace App\Http\Resources;

use App\Models\KbcTrio;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin KbcTrio */
class KbcResultResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'trio_id' => $this->id,
            'characters' => $this->resource->splits(),
        ];
    }
}
