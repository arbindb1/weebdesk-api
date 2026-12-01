<?php

namespace App\Http\Resources;

use App\Models\AuctionCharacter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Revealed character card: only used for drafted / resolved characters.
 *
 * @mixin AuctionCharacter
 */
class AuctionCharacterResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'anime_title' => $this->anime_title,
            'image_url' => $this->image_url,
            'power_level' => $this->power_level,
            'stats' => [
                'attack' => (int) $this->stats['attack'],
                'speed' => (int) $this->stats['speed'],
                'iq' => (int) $this->stats['iq'],
                'hax' => (int) $this->stats['hax'],
                'durability' => (int) $this->stats['durability'],
            ],
        ];
    }
}
