<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\WouldYouRatherIndexRequest;
use App\Http\Requests\Arcade\WouldYouRatherVoteRequest;
use App\Http\Resources\WyrPromptResource;
use App\Http\Resources\WyrResultResource;
use App\Models\WyrPrompt;
use App\Support\ExcludeIds;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WouldYouRatherController extends Controller
{
    private const BATCH = 20;

    public function index(WouldYouRatherIndexRequest $request): AnonymousResourceCollection
    {
        return WyrPromptResource::collection(
            ExcludeIds::pick(WyrPrompt::query(), $request->excludeIds(), self::BATCH),
        );
    }

    public function vote(WouldYouRatherVoteRequest $request): WyrResultResource
    {
        $prompt = WyrPrompt::query()->findOrFail($request->integer('prompt_id'));

        // A single UPDATE ... SET votes = votes + 1, so no votes are lost.
        $prompt->increment($request->input('choice') === 'a' ? 'votes_a' : 'votes_b');

        return new WyrResultResource($prompt->refresh());
    }
}
