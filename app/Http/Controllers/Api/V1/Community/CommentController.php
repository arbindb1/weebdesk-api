<?php

namespace App\Http\Controllers\Api\V1\Community;

use App\Http\Controllers\Controller;
use App\Http\Requests\Community\StoreCommentRequest;
use App\Http\Requests\Community\UpdateCommentRequest;
use App\Http\Requests\Community\VoteRequest;
use App\Http\Resources\CommentResource;
use App\Http\Resources\VoteResource;
use App\Models\Comment;
use App\Models\TierList;
use App\Services\VoteService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CommentController extends Controller
{
    private const TOP_LEVEL_PER_PAGE = 20;

    public function __construct(private VoteService $votes) {}

    public function index(Request $request, TierList $tierList): AnonymousResourceCollection
    {
        $comments = $tierList->comments()
            ->whereNull('parent_id')
            ->with(['user', 'replies.user'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::TOP_LEVEL_PER_PAGE);

        // The route is public, so the viewer is only known through a Sanctum token.
        if ($viewer = $request->user('sanctum')) {
            (new Collection($comments->items()))->load([
                'votes' => Comment::onlyVotesBy($viewer),
                'replies.votes' => Comment::onlyVotesBy($viewer),
            ]);
        }

        return CommentResource::collection($comments);
    }

    public function store(StoreCommentRequest $request, TierList $tierList): JsonResponse
    {
        $comment = $tierList->comments()->create([
            'user_id' => $request->user()->id,
            'parent_id' => $request->validated('parent_id'),
            'body' => $request->validated('body'),
        ]);

        $tierList->increment('comments_count');

        // A fresh model has no counter values until it is reloaded.
        return (new CommentResource($comment->refresh()->load('user')))->response()->setStatusCode(201);
    }

    public function update(UpdateCommentRequest $request, Comment $comment): CommentResource
    {
        $comment->update($request->validated());

        return new CommentResource($comment->load([
            'user',
            'votes' => Comment::onlyVotesBy($request->user()),
            'replies.user',
            'replies.votes' => Comment::onlyVotesBy($request->user()),
        ]));
    }

    public function destroy(Request $request, Comment $comment): JsonResponse
    {
        abort_if($comment->user_id !== $request->user()->id, 403);

        $comment->tierList()->decrement('comments_count', 1 + $comment->replies()->count());
        $comment->delete();

        return response()->json(null, 204);
    }

    public function vote(VoteRequest $request, Comment $comment): VoteResource
    {
        return new VoteResource($this->votes->apply($request->user(), $comment, (int) $request->validated('value')));
    }
}
