<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps the state array built by ConnectionsService. */
class ConnectionsResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $group = fn (array $group) => [
            'title' => $group['title'],
            'difficulty' => $group['difficulty'],
            'items' => $group['items'],
        ];

        return [
            'drop_date' => $this->resource['drop_date'],
            'status' => $this->resource['status'],
            'items' => $this->resource['items'],
            'mistakes_left' => $this->resource['mistakes_left'],
            'solved' => $this->resource['solved'],
            'finished' => $this->resource['finished'],
            'solved_groups' => array_map($group, $this->resource['solved_groups']),
            'groups' => $this->resource['groups'] === null ? null : array_map($group, $this->resource['groups']),
        ];
    }
}
