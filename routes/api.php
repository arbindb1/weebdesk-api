<?php

use App\Http\Controllers\Api\V1\Arcade\ArenaController;
use App\Http\Controllers\Api\V1\Arcade\DailyDropController;
use App\Http\Controllers\Api\V1\Arcade\MalClashController;
use App\Http\Controllers\Api\V1\Arcade\RedFlagController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Community\AnimePoolController;
use App\Http\Controllers\Api\V1\Community\CommentController;
use App\Http\Controllers\Api\V1\Community\TierListController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('login', [AuthController::class, 'login']);
        Route::post('logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    });

    // Public arcade — identified by X-Guest-UUID, no auth.
    Route::prefix('arcade')->middleware('guest.uuid')->group(function () {
        Route::get('mal-clash', [MalClashController::class, 'batch']);
        Route::post('mal-clash/guess', [MalClashController::class, 'guess']);

        Route::get('red-flag/characters', [RedFlagController::class, 'characters']);
        Route::post('red-flag/scan', [RedFlagController::class, 'scan']);

        Route::get('daily-drop', [DailyDropController::class, 'show']);
        Route::post('daily-drop/guess', [DailyDropController::class, 'guess']);

        Route::get('arena/bracket', [ArenaController::class, 'bracket']);
        Route::post('arena/vote', [ArenaController::class, 'vote']);
        Route::post('arena/next-round', [ArenaController::class, 'nextRound']);
    });

    // Reddit-style tier list community. Reads are public; writes require Sanctum auth.
    Route::prefix('tier-lists')->group(function () {
        Route::get('/', [TierListController::class, 'index']);
        Route::get('anime-pool', [AnimePoolController::class, 'index']);
        Route::get('{tierList}', [TierListController::class, 'show']);
        Route::get('{tierList}/comments', [CommentController::class, 'index']);

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('/', [TierListController::class, 'store']);
            Route::put('{tierList}', [TierListController::class, 'update']);
            Route::delete('{tierList}', [TierListController::class, 'destroy']);
            Route::post('{tierList}/votes', [TierListController::class, 'vote']);

            Route::post('{tierList}/comments', [CommentController::class, 'store']);
        });
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::put('comments/{comment}', [CommentController::class, 'update']);
        Route::delete('comments/{comment}', [CommentController::class, 'destroy']);
        Route::post('comments/{comment}/votes', [CommentController::class, 'vote']);
    });
});
