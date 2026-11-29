<?php

namespace App\Http\Controllers\Api\V1\Community;

use App\Http\Controllers\Controller;
use App\Http\Requests\Community\AnimePoolRequest;
use App\Http\Resources\AnimeSummaryResource;
use App\Models\Anime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Anime picker for the tier list builder. Reads only our own database. */
class AnimePoolController extends Controller
{
    private const DEFAULT_LIMIT = 50;

    public function index(AnimePoolRequest $request): AnonymousResourceCollection
    {
        $search = $request->string('q')->trim()->lower()->toString();

        $anime = Anime::query()
            ->select(AnimeSummaryResource::COLUMNS)
            ->when($search !== '', function (Builder $query) use ($search) {
                // Treat % and _ in the search term as literal characters.
                $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';

                $query->where(fn (Builder $match) => $match
                    ->whereRaw("lower(title) like ? escape '!'", [$pattern])
                    ->orWhereRaw("lower(title_english) like ? escape '!'", [$pattern]));
            })
            ->orderByDesc('members')
            ->orderBy('id')
            ->paginate($request->integer('limit', self::DEFAULT_LIMIT))
            ->withQueryString();

        return AnimeSummaryResource::collection($anime);
    }
}
