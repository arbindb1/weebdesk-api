<?php

namespace App\Http\Resources;

use App\Models\Anime;
use App\Models\Character;
use App\Support\AnimeTitles;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One uniform card for both anime and characters.
 *
 * @property Anime|Character $resource
 */
class CharadeCardResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $card = $this->resource;
        $type = $card instanceof Character ? 'character' : 'anime';

        return [
            'id' => $type.'_'.$card->id,
            'type' => $type,
            'label' => $card instanceof Character ? $card->name : $this->title($card),
            'subtitle' => $card instanceof Character ? $this->title($card->anime) : $this->details($card),
            'image_url' => $card->image_url,
            // For a character card these name the source anime.
            ...AnimeTitles::for($card instanceof Character ? $card->anime : $card),
        ];
    }

    /** English title first: it is quicker to read and shout out loud. */
    private function title(?Anime $anime): ?string
    {
        return $anime ? ($anime->title_english ?: $anime->title) : null;
    }

    private function details(Anime $anime): ?string
    {
        return implode(' • ', array_filter([$anime->year, $anime->type])) ?: null;
    }
}
