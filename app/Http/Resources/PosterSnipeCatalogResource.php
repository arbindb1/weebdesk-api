<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One searchable entry built by PosterSnipeCatalogService. */
class PosterSnipeCatalogResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'title' => $this->resource['title'],
            'display_title' => $this->resource['title_english'] ?: $this->resource['title'],
            'title_english' => $this->resource['title_english'] ?: $this->resource['title'],
            'title_japanese' => $this->resource['title'],
            'title_romaji' => $this->resource['title'],
            'aliases' => $this->resource['aliases'],
        ];
    }
}
