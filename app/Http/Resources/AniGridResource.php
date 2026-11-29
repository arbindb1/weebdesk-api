<?php

namespace App\Http\Resources;

use App\Services\AniGridConstraint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Wraps AniGridService::show(): today's constraints and the guest's board. */
class AniGridResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $constraint = fn (AniGridConstraint $c) => ['type' => $c->type, 'value' => $c->value, 'label' => $c->label()];

        return [
            'drop_date' => $this->resource['drop_date'],
            'rows' => array_map($constraint, $this->resource['rows']),
            'cols' => array_map($constraint, $this->resource['cols']),
            'board' => new AniGridBoardResource($this->resource['board']),
        ];
    }
}
