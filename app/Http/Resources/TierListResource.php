<?php

namespace App\Http\Resources;

use App\Models\Anime;
use App\Models\TierList;
use App\Support\AnimeTitles;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Expects TierList::loadItemAnime() to have run; load `votes` to fill `my_vote`.
 *
 * @mixin TierList
 */
class TierListResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'items' => $this->hydratedItems(),
            'post_type' => $this->post_type,
            // An empty map would be sent as [], which clients cannot read as an object.
            'metadata' => $this->metadata ?: null,
            'upvotes_count' => $this->upvotes_count,
            'downvotes_count' => $this->downvotes_count,
            'score' => $this->upvotes_count - $this->downvotes_count,
            'comments_count' => $this->comments_count,
            'my_vote' => $this->resource->voteBy($request->user('sanctum')),
            'user' => new UserResource($this->whenLoaded('user')),
            'created_at' => $this->created_at,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function hydratedItems(): array
    {
        /** @var Collection<int, Anime> $anime */
        $anime = $this->resource->getRelation('itemAnime');

        return array_map(function (array $item) use ($anime) {
            $match = $anime->get($item['anime_id']);

            return [
                'tier' => $item['tier'],
                'anime_id' => (int) $item['anime_id'],
                'title' => $match?->title,
                ...AnimeTitles::for($match),
                'image_url' => $match?->image_url,
            ];
        }, $this->items);
    }
}
