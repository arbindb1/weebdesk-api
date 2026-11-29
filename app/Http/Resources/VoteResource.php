<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps the result array from VoteService::apply(). */
class VoteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'value' => $this->resource['value'],
            'upvotes_count' => $this->resource['upvotes_count'],
            'downvotes_count' => $this->resource['downvotes_count'],
        ];
    }
}
