<?php

namespace App\Http\Resources;

use App\Models\Anime;
use App\Support\AnimeTitles;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Anime */
class AnimeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            ...AnimeTitles::for($this->resource),
            'image_url' => $this->image_url,
            'type' => $this->type,
            'episodes' => $this->episodes,
            'score' => $this->score,
            'year' => $this->year,
        ];
    }
}
