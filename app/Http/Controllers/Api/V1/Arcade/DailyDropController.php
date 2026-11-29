<?php

namespace App\Http\Controllers\Api\V1\Arcade;

use App\Http\Controllers\Controller;
use App\Http\Requests\Arcade\DailyDropGuessRequest;
use App\Http\Resources\DailyDropResource;
use App\Services\DailyDropService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DailyDropController extends Controller
{
    public function __construct(private DailyDropService $drops) {}

    public function show(Request $request): DailyDropResource
    {
        $attempt = $this->drops->attemptFor($request->attributes->get('guest_uuid'), Carbon::today());

        return new DailyDropResource([
            'attempt' => $attempt,
            'finished' => $this->drops->isFinished($attempt),
            'clue' => $this->drops->clue($attempt->anime, $attempt->guesses_used),
        ]);
    }

    public function guess(DailyDropGuessRequest $request): DailyDropResource
    {
        $attempt = $this->drops->attemptFor($request->attributes->get('guest_uuid'), Carbon::today());

        abort_if($this->drops->isFinished($attempt), 422, 'This Daily Drop is already finished.');

        $correct = $this->drops->guess($attempt->anime, $request->validated('guess'));

        $attempt->increment('guesses_used');
        if ($correct) {
            $attempt->update(['solved' => true]);
        }

        return new DailyDropResource([
            'attempt' => $attempt,
            'finished' => $this->drops->isFinished($attempt),
            'correct' => $correct,
            'clue' => $this->drops->clue($attempt->anime, $attempt->guesses_used),
        ]);
    }
}
