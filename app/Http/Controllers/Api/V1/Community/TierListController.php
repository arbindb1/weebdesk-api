<?php

namespace App\Http\Controllers\Api\V1\Community;

use App\Http\Controllers\Controller;
use App\Http\Requests\Community\StoreTierListRequest;
use App\Http\Requests\Community\TierListIndexRequest;
use App\Http\Requests\Community\UpdateTierListRequest;
use App\Http\Requests\Community\VoteRequest;
use App\Http\Resources\TierListResource;
use App\Http\Resources\VoteResource;
use App\Models\TierList;
use App\Models\User;
use App\Services\HotScoreService;
use App\Services\VoteService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

class TierListController extends Controller
{
    public function __construct(private VoteService $votes, private HotScoreService $hot) {}

    public function index(TierListIndexRequest $request): AnonymousResourceCollection
    {
        $perPage = (int) config('tier_lists.per_page');
        $query = TierList::query()->with('user');

        $tierLists = match ($request->validated('sort') ?? 'new') {
            'top' => $query->orderByRaw('upvotes_count - downvotes_count desc')->paginate($perPage),
            'hot' => $this->hotPage($query, $perPage, $request),
            default => $query->orderByDesc('created_at')->paginate($perPage),
        };

        // Pagination links must keep `sort`, or "next" silently falls back to "new".
        $tierLists->withQueryString();

        // The route is public, so the viewer is only known through a Sanctum token.
        $this->prepare(new Collection($tierLists->items()), $request->user('sanctum'));

        return TierListResource::collection($tierLists);
    }

    public function show(Request $request, TierList $tierList): TierListResource
    {
        return $this->resourceFor($tierList, $request->user('sanctum'));
    }

    public function store(StoreTierListRequest $request): JsonResponse
    {
        // A shared result card has no tiers, but the column is not nullable.
        $tierList = $request->user()->tierLists()->create($request->postData() + ['items' => []]);

        // A fresh model has no counter values until it is reloaded.
        return $this->resourceFor($tierList->refresh(), $request->user())->response()->setStatusCode(201);
    }

    public function update(UpdateTierListRequest $request, TierList $tierList): TierListResource
    {
        $tierList->update($request->postData());

        return $this->resourceFor($tierList, $request->user());
    }

    public function destroy(Request $request, TierList $tierList): JsonResponse
    {
        abort_if($tierList->user_id !== $request->user()->id, 403);

        $tierList->delete();

        return response()->json(null, 204);
    }

    public function vote(VoteRequest $request, TierList $tierList): VoteResource
    {
        return new VoteResource($this->votes->apply($request->user(), $tierList, (int) $request->validated('value')));
    }

    private function resourceFor(TierList $tierList, ?User $viewer): TierListResource
    {
        $this->prepare(new Collection([$tierList->load('user')]), $viewer);

        return new TierListResource($tierList);
    }

    /**
     * Batch-load what TierListResource reads, to avoid a query per tier list.
     *
     * @param  Collection<int, TierList>  $tierLists
     */
    private function prepare(Collection $tierLists, ?User $viewer): void
    {
        TierList::loadItemAnime($tierLists);

        if ($viewer) {
            $tierLists->load(['votes' => TierList::onlyVotesBy($viewer)]);
        }
    }

    /**
     * @param  Builder<TierList>  $query
     * @return LengthAwarePaginator<int, TierList>
     */
    private function hotPage(Builder $query, int $perPage, TierListIndexRequest $request): LengthAwarePaginator
    {
        $page = (int) ($request->validated('page') ?? 1);

        $candidates = $query->orderByDesc('created_at')
            ->limit(config('tier_lists.hot_candidate_pool'))
            ->get();

        $sorted = $candidates
            ->sortByDesc(fn (TierList $t) => $this->hot->score($t->upvotes_count, $t->downvotes_count, $t->created_at))
            ->values();

        return new LengthAwarePaginator(
            $sorted->forPage($page, $perPage)->values(),
            $sorted->count(),
            $perPage,
            $page,
            ['path' => $request->url()],
        );
    }
}
