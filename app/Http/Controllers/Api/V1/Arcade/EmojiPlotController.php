<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\EmojiPlotGuessRequest;
use App\Http\Resources\EmojiPlotResource;
use App\Services\EmojiPlotService;
use Illuminate\Http\Request;

class EmojiPlotController extends Controller
{
    public function __construct(private EmojiPlotService $plot) {}

    public function show(Request $request): EmojiPlotResource
    {
        return new EmojiPlotResource($this->plot->show($request->attributes->get('guest_uuid')));
    }

    public function guess(EmojiPlotGuessRequest $request): EmojiPlotResource
    {
        return new EmojiPlotResource($this->plot->guess(
            $request->attributes->get('guest_uuid'),
            $request->validated('guess'),
        ));
    }
}
