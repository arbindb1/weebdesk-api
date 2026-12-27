<?php

use App\Http\Controllers\Api\V1\AnimeBlitzPvpController;
use App\Http\Controllers\Api\V1\AnimeChainPvpController;
use App\Http\Controllers\Api\V1\AnimeFibbageController;
use App\Http\Controllers\Api\V1\AnimeTicTacToePvpController;
use App\Http\Controllers\Api\V1\Arcade\AniGridController;
use App\Http\Controllers\Api\V1\Arcade\ArenaController;
use App\Http\Controllers\Api\V1\Arcade\BlindRankController;
use App\Http\Controllers\Api\V1\Arcade\BlitzController;
use App\Http\Controllers\Api\V1\Arcade\CharacterWordleController;
use App\Http\Controllers\Api\V1\Arcade\ChronoDropController;
use App\Http\Controllers\Api\V1\Arcade\ConnectionsController;
use App\Http\Controllers\Api\V1\Arcade\DailyDropController;
use App\Http\Controllers\Api\V1\Arcade\EmojiPlotController;
use App\Http\Controllers\Api\V1\Arcade\GatekeeperController;
use App\Http\Controllers\Api\V1\Arcade\GuessWhoController;
use App\Http\Controllers\Api\V1\Arcade\ImposterController;
use App\Http\Controllers\Api\V1\Arcade\KeepBenchCutController;
use App\Http\Controllers\Api\V1\Arcade\MalClashController;
use App\Http\Controllers\Api\V1\Arcade\PosterSnipeController;
use App\Http\Controllers\Api\V1\Arcade\SquadAuctionController;
use App\Http\Controllers\Api\V1\Arcade\WouldYouRatherController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Community\AnimePoolController;
use App\Http\Controllers\Api\V1\Community\CommentController;
use App\Http\Controllers\Api\V1\Community\TierListController;
use App\Http\Controllers\Api\V1\LeagueController;
use App\Http\Controllers\Api\V1\MascotWardrobeController;
use App\Http\Controllers\Api\V1\MatchHistoryController;
use App\Http\Controllers\Api\V1\Multiplayer\MultiplayerController;
use App\Http\Controllers\Api\V1\PassAndPlay\CharadesController;
use App\Http\Controllers\Api\V1\PassAndPlay\PassTheBombController;
use App\Http\Controllers\Api\V1\PassAndPlay\WeebFeudController;
use App\Http\Controllers\Api\V1\PassAndPlayController;
use App\Http\Controllers\Api\V1\PosterSnipePvpController;
use App\Http\Controllers\Api\V1\ProgressionController;
use App\Http\Controllers\Api\V1\TheFloorPvpController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('login', [AuthController::class, 'login']);
        Route::post('logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    });

    // Public arcade — identified by X-Guest-UUID, no auth.
    Route::prefix('arcade')->middleware(['guest.uuid', 'throttle:arcade'])->group(function () {
        Route::get('mal-clash', [MalClashController::class, 'batch']);
        Route::post('mal-clash/guess', [MalClashController::class, 'guess']);

        Route::get('daily-drop', [DailyDropController::class, 'show']);
        Route::post('daily-drop/guess', [DailyDropController::class, 'guess']);

        Route::get('arena/bracket', [ArenaController::class, 'bracket']);
        Route::post('arena/vote', [ArenaController::class, 'vote']);
        Route::post('arena/next-round', [ArenaController::class, 'nextRound']);

        Route::get('blind-rank', [BlindRankController::class, 'index']);
        Route::get('blitz', [BlitzController::class, 'index']);
        Route::get('chrono-drop', [ChronoDropController::class, 'index']);

        Route::get('poster-snipe', [PosterSnipeController::class, 'show']);
        Route::post('poster-snipe/guess', [PosterSnipeController::class, 'guess']);
        Route::post('poster-snipe/skip', [PosterSnipeController::class, 'skip']);
        Route::get('poster-snipe/catalog', [PosterSnipeController::class, 'catalog']);

        Route::get('character-wordle', [CharacterWordleController::class, 'show']);
        Route::post('character-wordle/guess', [CharacterWordleController::class, 'guess']);

        Route::get('anigrid', [AniGridController::class, 'show']);
        Route::post('anigrid/guess', [AniGridController::class, 'guess']);

        Route::get('connections', [ConnectionsController::class, 'show']);
        Route::post('connections/guess', [ConnectionsController::class, 'guess']);

        Route::get('emoji-plot', [EmojiPlotController::class, 'show']);
        Route::post('emoji-plot/guess', [EmojiPlotController::class, 'guess']);

        Route::get('keep-bench-cut', [KeepBenchCutController::class, 'index']);
        Route::post('keep-bench-cut/vote', [KeepBenchCutController::class, 'vote']);

        Route::get('would-you-rather', [WouldYouRatherController::class, 'index']);
        Route::post('would-you-rather/vote', [WouldYouRatherController::class, 'vote']);

        Route::get('gatekeeper/deck', [GatekeeperController::class, 'deck']);

        Route::prefix('squad-auction/rooms')->group(function () {
            Route::post('/', [SquadAuctionController::class, 'store']);
            Route::get('{code}', [SquadAuctionController::class, 'show']);
            Route::post('{code}/join', [SquadAuctionController::class, 'join']);
            Route::post('{code}/bid', [SquadAuctionController::class, 'bid']);
        });

        Route::prefix('guess-who/rooms')->group(function () {
            Route::post('/', [GuessWhoController::class, 'store']);
            Route::get('{code}', [GuessWhoController::class, 'show']);
            Route::post('{code}/join', [GuessWhoController::class, 'join']);
            Route::post('{code}/pick', [GuessWhoController::class, 'pick']);
            Route::post('{code}/ask', [GuessWhoController::class, 'ask']);
            Route::post('{code}/guess', [GuessWhoController::class, 'guess']);
        });

        Route::prefix('imposter/rooms')->group(function () {
            Route::post('/', [ImposterController::class, 'store']);
            Route::get('{code}', [ImposterController::class, 'show']);
            Route::post('{code}/join', [ImposterController::class, 'join']);
            Route::post('{code}/start', [ImposterController::class, 'start']);
            Route::post('{code}/clue', [ImposterController::class, 'clue']);
            Route::post('{code}/vote', [ImposterController::class, 'vote']);
            Route::post('{code}/next-round', [ImposterController::class, 'nextRound']);
        });
    });

    // Offline-friendly party games, guest-identified like the solo arcade.
    Route::prefix('pass-and-play')->middleware(['guest.uuid', 'throttle:arcade'])->group(function () {
        Route::get('bomb/prompts', [PassTheBombController::class, 'index']);
        Route::get('charades/cards', [CharadesController::class, 'cards']);
        Route::get('weeb-feud/questions', [WeebFeudController::class, 'index']);

        // Unified party-deck API (Phase 4A).
        Route::get('decks', [PassAndPlayController::class, 'decks']);
        Route::get('forehead-charades/deck', [PassAndPlayController::class, 'foreheadCharades']);
        Route::get('pass-the-bomb/prompts', [PassAndPlayController::class, 'passTheBomb']);
        Route::get('family-feud/boards', [PassAndPlayController::class, 'familyFeud']);
        Route::post('complete', [PassAndPlayController::class, 'complete'])->middleware('throttle:20,1');
    });

    // XP, levels, coins and streaks — guest-identified, rewards computed server-side.
    Route::prefix('progression')->middleware(['guest.uuid', 'throttle:arcade'])->group(function () {
        Route::get('me', [ProgressionController::class, 'me']);
        Route::post('record-match', [ProgressionController::class, 'recordMatch']);
    });

    Route::prefix('leagues')->middleware(['guest.uuid', 'throttle:arcade'])->group(function () {
        Route::get('current', [LeagueController::class, 'current']);
        Route::post('claim-reward', [LeagueController::class, 'claimReward']);
        Route::get('history', [LeagueController::class, 'history']);
    });

    Route::middleware(['guest.uuid', 'throttle:arcade'])->group(function () {
        Route::get('matches/history', [MatchHistoryController::class, 'history']);
        Route::get('matches/stats', [MatchHistoryController::class, 'stats']);
        Route::get('leaderboard/elo', [MatchHistoryController::class, 'eloLeaderboard']);
    });

    Route::prefix('multiplayer')->middleware(['guest.uuid', 'throttle:arcade'])->group(function () {
        Route::post('broadcast-auth', [MultiplayerController::class, 'broadcastAuth']);

        Route::get('active-room', [MultiplayerController::class, 'activeRoom']);
        Route::post('rooms', [MultiplayerController::class, 'store']);
        Route::get('rooms/{code}/preview', [MultiplayerController::class, 'preview']);
        Route::post('rooms/{code}/rematch', [MultiplayerController::class, 'rematch']);
        Route::post('rooms/{code}/kick', [MultiplayerController::class, 'kick']);
        Route::get('rooms/{code}', [MultiplayerController::class, 'show']);
        Route::post('rooms/{code}/join', [MultiplayerController::class, 'join']);
        Route::post('rooms/{code}/ready', [MultiplayerController::class, 'ready']);
        Route::post('rooms/{code}/leave', [MultiplayerController::class, 'leave']);
        Route::post('rooms/{code}/start', [MultiplayerController::class, 'start']);

        Route::get('rooms/{code}/poster-snipe/state', [PosterSnipePvpController::class, 'state']);
        Route::post('rooms/{code}/poster-snipe/answer', [PosterSnipePvpController::class, 'answer']);
        Route::post('rooms/{code}/poster-snipe/tick', [PosterSnipePvpController::class, 'tick']);
        Route::post('rooms/{code}/poster-snipe/forfeit', [PosterSnipePvpController::class, 'forfeit']);

        Route::get('rooms/{code}/anime-blitz/state', [AnimeBlitzPvpController::class, 'state']);
        Route::post('rooms/{code}/anime-blitz/answer', [AnimeBlitzPvpController::class, 'answer']);
        Route::post('rooms/{code}/anime-blitz/tick', [AnimeBlitzPvpController::class, 'tick']);
        Route::post('rooms/{code}/anime-blitz/forfeit', [AnimeBlitzPvpController::class, 'forfeit']);

        Route::get('rooms/{code}/anime-chain/state', [AnimeChainPvpController::class, 'state']);
        Route::get('rooms/{code}/anime-chain/suggest', [AnimeChainPvpController::class, 'suggest']);
        Route::post('rooms/{code}/anime-chain/submit', [AnimeChainPvpController::class, 'submit']);
        Route::post('rooms/{code}/anime-chain/tick', [AnimeChainPvpController::class, 'tick']);
        Route::post('rooms/{code}/anime-chain/forfeit', [AnimeChainPvpController::class, 'forfeit']);

        Route::get('rooms/{code}/tic-tac-toe/state', [AnimeTicTacToePvpController::class, 'state']);
        Route::get('rooms/{code}/tic-tac-toe/suggest', [AnimeTicTacToePvpController::class, 'suggest']);
        Route::post('rooms/{code}/tic-tac-toe/move', [AnimeTicTacToePvpController::class, 'move']);
        Route::post('rooms/{code}/tic-tac-toe/tick', [AnimeTicTacToePvpController::class, 'tick']);
        Route::post('rooms/{code}/tic-tac-toe/forfeit', [AnimeTicTacToePvpController::class, 'forfeit']);

        Route::get('rooms/{code}/the-floor/state', [TheFloorPvpController::class, 'state']);
        Route::get('rooms/{code}/the-floor/suggest', [TheFloorPvpController::class, 'suggest']);
        Route::post('rooms/{code}/the-floor/guess', [TheFloorPvpController::class, 'guess']);
        Route::post('rooms/{code}/the-floor/pass', [TheFloorPvpController::class, 'pass']);
        Route::post('rooms/{code}/the-floor/tick', [TheFloorPvpController::class, 'tick']);
        Route::post('rooms/{code}/the-floor/forfeit', [TheFloorPvpController::class, 'forfeit']);

        Route::get('rooms/{code}/fibbage/state', [AnimeFibbageController::class, 'state']);
        Route::post('rooms/{code}/fibbage/lie', [AnimeFibbageController::class, 'lie']);
        Route::post('rooms/{code}/fibbage/vote', [AnimeFibbageController::class, 'vote']);
        Route::post('rooms/{code}/fibbage/tick', [AnimeFibbageController::class, 'tick']);
        Route::post('rooms/{code}/fibbage/leave', [AnimeFibbageController::class, 'leave']);

        Route::post('queue/join', [MultiplayerController::class, 'joinQueue']);
        Route::delete('queue/leave', [MultiplayerController::class, 'leaveQueue']);
        Route::get('queue/status', [MultiplayerController::class, 'queueStatus']);
    });

    Route::prefix('mascot')->middleware(['guest.uuid', 'throttle:arcade'])->group(function () {
        Route::get('wardrobe', [MascotWardrobeController::class, 'wardrobe']);
        Route::post('unlock', [MascotWardrobeController::class, 'unlock']);
        Route::put('loadout', [MascotWardrobeController::class, 'updateLoadout']);
    });

    // Audio players can't send X-Guest-UUID; the signed URL is the credential.
    // Redirects to the theme file so its title-bearing filename stays out of the JSON.
    Route::get('arcade/daily-drop/audio/{attempt}', [DailyDropController::class, 'audio'])
        ->middleware(['signed', 'throttle:arcade'])
        ->name('daily-drop.audio');

    // Reddit-style tier list community. Reads are public; writes require Sanctum auth.
    Route::prefix('tier-lists')->middleware('throttle:community')->group(function () {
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

    Route::middleware(['auth:sanctum', 'throttle:community'])->group(function () {
        Route::put('comments/{comment}', [CommentController::class, 'update']);
        Route::delete('comments/{comment}', [CommentController::class, 'destroy']);
        Route::post('comments/{comment}/votes', [CommentController::class, 'vote']);
    });
});
