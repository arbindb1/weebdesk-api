<?php

namespace App\Http\Controllers\Api\V1\PassAndPlay;

use App\Http\Controllers\Controller;
use App\Http\Requests\PassAndPlay\WeebFeudRequest;
use App\Http\Resources\WeebFeudQuestionResource;
use App\Models\WeebFeudQuestion;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WeebFeudController extends Controller
{
    public function index(WeebFeudRequest $request): AnonymousResourceCollection
    {
        $category = $request->validated('category') ?? 'all';
        $difficulty = $request->validated('difficulty') ?? 'all';

        $questions = WeebFeudQuestion::query()
            ->where('is_active', true)
            ->when($category !== 'all', fn ($query) => $query->where('category', $category))
            ->when($difficulty !== 'all', fn ($query) => $query->where('difficulty', $difficulty))
            ->inRandomOrder()
            ->limit((int) ($request->validated('count') ?? 10))
            ->get(['id', 'prompt', 'category', 'difficulty', 'answers']);

        return WeebFeudQuestionResource::collection($questions)->additional(['meta' => [
            'total' => $questions->count(),
            'category' => $category,
            'difficulty' => $difficulty,
            'available_categories' => WeebFeudQuestion::CATEGORIES,
        ]]);
    }
}
