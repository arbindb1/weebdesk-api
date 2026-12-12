<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps the array from ArcadePoolService::survivalPool(). */
class TruckKunPoolResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'bosses' => SurvivalBossResource::collection($this->resource['bosses']),
            'cards' => SurvivalCardResource::collection($this->resource['cards']),
        ];
    }
}
