<?php

namespace App\Http\Controllers\Api\V1\PassAndPlay;

use App\Http\Controllers\Controller;
use App\Http\Requests\PassAndPlay\PassTheBombRequest;
use App\Http\Resources\PassTheBombPromptResource;
use App\Models\PassTheBombPrompt;
use App\Support\ExcludeIds;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PassTheBombController extends Controller
{
    public function index(PassTheBombRequest $request): AnonymousResourceCollection
    {
        $category = $request->validated('category') ?? 'all';
        $difficulty = $request->validated('difficulty') ?? 'all';

        $query = PassTheBombPrompt::query()
            ->select(['id', 'prompt', 'category', 'difficulty'])
            ->where('is_active', true)
            ->when($category !== 'all', fn ($query) => $query->where('category', $category))
            ->when($difficulty !== 'all', fn ($query) => $query->where('difficulty', $difficulty));

        $prompts = ExcludeIds::pick($query, $request->excludeIds(), (int) ($request->validated('count') ?? 40));

        return PassTheBombPromptResource::collection($prompts)->additional(['meta' => [
            'total' => $prompts->count(),
            'category' => $category,
            'difficulty' => $difficulty,
            'available_categories' => PassTheBombPrompt::CATEGORIES,
        ]]);
    }
}
