<?php

namespace App\Http\Resources;

use App\Models\MascotItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MascotItem */
class MascotItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $attributes = $this->resource->getAttributes();

        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'slot' => $this->slot,
            'rarity' => $this->rarity,
            'price_coins' => $this->price_coins,
            'unlock_level' => $this->unlock_level,
            'is_default' => $this->is_default,
            'asset_key' => $this->asset_key,
            'metadata' => $this->metadata,
            // Player-specific flags exist on catalog rows only.
            $this->mergeWhen(array_key_exists('is_owned', $attributes), fn () => [
                'is_owned' => $attributes['is_owned'],
                'is_equipped' => $attributes['is_equipped'],
                'can_afford' => $attributes['can_afford'],
                'meets_level' => $attributes['meets_level'],
            ]),
        ];
    }
}
