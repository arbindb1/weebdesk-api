<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\ArenaBracketRequest;
use App\Http\Requests\Arcade\ArenaNextRoundRequest;
use App\Http\Requests\Arcade\ArenaVoteRequest;
use App\Http\Resources\AnimeSummaryResource;
use App\Http\Resources\ArenaResultResource;
use App\Http\Resources\ArenaRoundResource;
use App\Models\Anime;
use App\Services\ArenaService;

class ArenaController extends Controller
{
    public function __construct(private ArenaService $arena) {}

    public function bracket(ArenaBracketRequest $request): ArenaRoundResource
    {
        $size = (int) ($request->validated('size') ?? config('arena.bracket_size'));

        return new ArenaRoundResource(['pairs' => $this->arena->bracket($size)]);
    }

    public function vote(ArenaVoteRequest $request): ArenaResultResource
    {
        $data = $request->validated();

        return new ArenaResultResource($this->arena->vote(
            Anime::findOrFail($request->integer('left_id')),
            Anime::findOrFail($request->integer('right_id')),
            $data['stat'] ?? config('arena.default_stat'),
            $data['picked_id'],
        ));
    }

    public function nextRound(ArenaNextRoundRequest $request): ArenaRoundResource
    {
        // Only public card fields: stats must not leak before the next vote.
        $winners = array_values(
            Anime::query()->whereIn('id', $request->validated('winner_ids'))->get(AnimeSummaryResource::COLUMNS)->all()
        );

        return new ArenaRoundResource($this->arena->nextRound($winners));
    }
}
