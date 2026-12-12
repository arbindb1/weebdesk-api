<?php

namespace App\Http\Resources;

use App\Models\SurvivalCard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SurvivalCard */
class SurvivalCardResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'cost' => $this->cost,
            'power' => $this->power,
            'description' => $this->description,
            'image_url' => $this->image_url,
        ];
    }
}
