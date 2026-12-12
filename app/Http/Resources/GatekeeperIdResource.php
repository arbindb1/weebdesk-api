<?php

namespace App\Http\Resources;

use App\Models\GatekeeperId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin GatekeeperId */
class GatekeeperIdResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'anime_title' => $this->anime_title,
            'image_url' => $this->image_url,
            'fields' => $this->fields,
            'verdict' => $this->verdict,
            'reason' => $this->reason,
        ];
    }
}
