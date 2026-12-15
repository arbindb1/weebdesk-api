<?php

namespace App\Http\Resources;

use App\Models\Anime;
use App\Support\AnimeTitles;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public card view of an anime: no stats, safe to show before a game reveals them.
 *
 * @mixin Anime
 */
class AnimeSummaryResource extends JsonResource
{
    /** Columns this resource reads; select only these. */
    public const COLUMNS = ['id', 'title', 'title_english', 'image_url'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            ...AnimeTitles::for($this->resource),
            'image_url' => $this->image_url,
            // Only set by the franchise-grouped search.
            'aliases' => $this->whenHas('aliases'),
        ];
    }
}
