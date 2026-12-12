<?php

namespace App\Http\Resources;

use App\Models\SurvivalBoss;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SurvivalBoss */
class SurvivalBossResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'anime_title' => $this->anime_title,
            'image_url' => $this->image_url,
            'tier' => $this->tier,
            'hp' => $this->hp,
            'attack' => $this->attack,
            'weakness' => $this->weakness,
        ];
    }
}
