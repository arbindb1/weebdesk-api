<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\BlitzRequest;
use App\Http\Resources\BlitzQuestionResource;
use App\Services\BlitzService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BlitzController extends Controller
{
    public function index(BlitzRequest $request, BlitzService $blitz): AnonymousResourceCollection
    {
        return BlitzQuestionResource::collection($blitz->round($request->validated('mode') ?? 'all', $request->excludeIds()));
    }
}
