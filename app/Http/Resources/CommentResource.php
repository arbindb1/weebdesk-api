<?php

namespace App\Http\Resources;

use App\Models\Comment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Load `votes` to fill `my_vote`.
 *
 * @mixin Comment
 */
class CommentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'body' => $this->body,
            'upvotes_count' => $this->upvotes_count,
            'downvotes_count' => $this->downvotes_count,
            'score' => $this->upvotes_count - $this->downvotes_count,
            'my_vote' => $this->resource->voteBy($request->user('sanctum')),
            'user' => new UserResource($this->whenLoaded('user')),
            // Always a list: replies are one level deep, so a reply's own list is empty.
            'replies' => $this->relationLoaded('replies') ? CommentResource::collection($this->replies) : [],
            'created_at' => $this->created_at,
        ];
    }
}
