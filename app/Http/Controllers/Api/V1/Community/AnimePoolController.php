<?php

namespace App\Http\Controllers\Api\V1\Community;

use App\Http\Controllers\Controller;
use App\Http\Requests\Community\AnimePoolRequest;
use App\Http\Resources\AnimeSummaryResource;
use App\Models\Anime;
use App\Services\AnimeFranchiseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

/** Anime picker for the tier list builder. Reads only our own database. */
class AnimePoolController extends Controller
{
    private const DEFAULT_LIMIT = 50;

    public function __construct(private AnimeFranchiseService $franchises) {}

    public function index(AnimePoolRequest $request): AnonymousResourceCollection
    {
        // Poster Snipe's search: one row per series instead of one per season or movie.
        if ($request->validated('group') === 'franchise') {
            return AnimeSummaryResource::collection($this->series($request));
        }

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

    /** @return LengthAwarePaginator<int, Anime> */
    private function series(AnimePoolRequest $request): LengthAwarePaginator
    {
        $search = $this->franchises->key($request->string('q')->toString());
        $limit = $request->integer('limit', self::DEFAULT_LIMIT);
        $page = max(1, $request->integer('page', 1));

        // Matched on names without spaces or punctuation: "spy x family" finds "SPY×FAMILY".
        $matches = collect($this->franchises->series())
            ->filter(fn (array $series) => $search === '' || collect([$series['title'], ...$series['aliases']])
                ->contains(fn (string $name) => str_contains($this->franchises->key($name), $search)))
            ->sortBy([['members', 'desc'], ['id', 'asc']])
            ->values();

        $slice = $matches->forPage($page, $limit);
        $images = Anime::query()->whereKey($slice->pluck('id')->all())->pluck('image_url', 'id');

        $rows = $slice->map(fn (array $series) => (new Anime)->forceFill([
            'id' => $series['id'],
            'title' => $series['title'],
            'title_english' => $series['title_english'],
            'image_url' => $images[$series['id']] ?? null,
            'aliases' => $series['aliases'],
        ]))->values();

        return (new LengthAwarePaginator($rows, $matches->count(), $limit, $page, ['path' => $request->url()]))
            ->withQueryString();
    }
}
