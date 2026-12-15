<?php

namespace App\Http\Resources;

use App\Models\Anime;
use App\Support\AnimeTitles;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Anime */
class ClashAnimeResource extends JsonResource
{
    public function __construct($resource, private string $stat, private bool $revealed = true)
    {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            ...AnimeTitles::for($this->resource),
            'image_url' => $this->image_url,
            'value' => $this->revealed ? $this->{$this->stat} : null,
        ];
    }
}
