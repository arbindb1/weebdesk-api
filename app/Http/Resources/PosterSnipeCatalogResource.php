<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One searchable entry built by PosterSnipeCatalogService. */
class PosterSnipeCatalogResource extends JsonResource
{
    /** @return array{id: int, title: string, aliases: list<string>} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'title' => $this->resource['title'],
            'aliases' => $this->resource['aliases'],
        ];
    }
}
