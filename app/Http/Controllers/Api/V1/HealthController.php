<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Anime;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Readiness probe. Reports status words only: never error text, versions or config. */
class HealthController extends Controller
{
    /** PvP decks cannot be built from a smaller catalog. */
    private const MIN_ANIME = 10;

    public function __invoke(): JsonResponse
    {
        $database = 'down';
        $ready = false;
        try {
            DB::select('SELECT 1');
            $database = 'up';
            $ready = Anime::query()->count() >= self::MIN_ANIME;
        } catch (Throwable $e) {
            report($e);
        }

        return response()->json([
            'status' => $ready ? 'ok' : 'unavailable',
            'database' => $database,
            'timestamp' => now()->utc()->toIso8601ZuluString(),
        ], $ready ? 200 : 503);
    }
}
