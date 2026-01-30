<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CoinController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\MatchController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\StatisticsController;  
use App\Http\Controllers\DailyRewardController;
use App\Http\Controllers\LeaderboardController;

// Public leaderboard (visible to all, including anonymous)
Route::get('/leaderboards/global', [LeaderboardController::class, 'getGlobalLeaderboard']);

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/register', [AuthController::class, 'register']);
});

// Server-to-server route (WebSocket server calls this) - requires secret header
Route::post('/games/finalize-complete', [GameController::class, 'finalizeCompleteGame'])
    ->middleware('websocket.secret');

Route::get('/statistics/public', [StatisticsController::class, 'getPublicStatistics']);
// Server-to-server route for match finalization
Route::post('/matches/finalize-complete', [MatchController::class, 'finalizeCompleteMatch'])
    ->middleware('websocket.secret');

// --- GUEST ROUTES (Anonymous single-player games and matches) ---
// These routes allow anonymous users to play against the bot
// Nothing is stored in the database, only in cache
Route::prefix('guest')->group(function () {
    // Single games
    Route::post('/games', [GameController::class, 'createGuestGame']);
    Route::get('/games/{gameId}', [GameController::class, 'getGuestGame']);
    Route::post('/games/{gameId}/play', [GameController::class, 'playGuestCard'])
        ->middleware('throttle:60,1');
    Route::post('/games/{gameId}/continue', [GameController::class, 'continueGuestGame'])
        ->middleware('throttle:60,1');

    // Matches (first to 4 wins, no stakes)
    Route::post('/matches', [GameController::class, 'createGuestMatch']);
    Route::get('/matches/{matchId}', [GameController::class, 'getGuestMatch']);
    Route::post('/matches/{matchId}/play', [GameController::class, 'playGuestMatchCard'])
        ->middleware('throttle:60,1');
    Route::post('/matches/{matchId}/continue', [GameController::class, 'continueGuestMatch'])
        ->middleware('throttle:60,1');
    Route::post('/matches/{matchId}/next-game', [GameController::class, 'startNextGuestMatchGame'])
        ->middleware('throttle:60,1');
});


Route::middleware(['auth:sanctum', 'can:admin-only'])->group(function () {
    Route::get('/statistics/admin', [StatisticsController::class, 'getAdminStatistics']);
});

Route::middleware(['auth:sanctum', 'check.blocked'])->group(function () {
    // --- ROTAS COMUNS (Qualquer utilizador logado) ---
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('/users/me', function (Request $request) { return $request->user(); });
    Route::post('/users/me', [AuthController::class, 'updateProfile']);
    Route::put('/users/me/password', [AuthController::class, 'updatePassword']);

    // --- ROTAS DE JOGADOR (Apenas Player - Gameplay e Moedas) ---
    Route::middleware('can:player-only')->group(function () {
        Route::delete('/users/me', [AuthController::class, 'deleteAccount']);

        // Coin routes
        Route::get('/coins/transactions', [CoinController::class, 'getTransactions']);
        Route::post('/coins/purchase', [CoinController::class, 'purchaseCoins']);

        // Personal stats (leaderboard/me)
        Route::get('/leaderboards/me', [LeaderboardController::class, 'getPlayerStats']);

        // Game routes - SPECIFIC ROUTES FIRST (before {gameId} wildcard)
        Route::get('/games/pending', [GameController::class, 'listPending']);
        Route::get('/games/history', [GameController::class, 'getHistory']);
        Route::post('/games/single-player', [GameController::class, 'createSinglePlayer']);
        Route::post('/games/multiplayer', [GameController::class, 'createMultiplayer']);

        // Game routes with {gameId} wildcard - AFTER specific routes
        Route::get('/games/{gameId}', [GameController::class, 'getGame']);
        Route::post('/games/{gameId}/play', [GameController::class, 'playCard'])
            ->middleware('throttle:60,1');
        Route::post('/games/{gameId}/continue', [GameController::class, 'continueGame'])
            ->middleware('throttle:60,1');
        Route::post('/games/{gameId}/join', [GameController::class, 'joinGame'])
            ->middleware('throttle:10,1'); // Lower limit for join actions
        Route::post('/games/{gameId}/finalize', [GameController::class, 'finalizeGame']);

        // Single-player match routes (First to 4 wins vs bot, no stakes)
        Route::post('/matches/single-player', [GameController::class, 'createAuthSinglePlayerMatch']);
        Route::get('/matches/single-player/{matchId}', [GameController::class, 'getAuthSinglePlayerMatch']);
        Route::post('/matches/single-player/{matchId}/play', [GameController::class, 'playAuthSinglePlayerMatchCard'])
            ->middleware('throttle:60,1');
        Route::post('/matches/single-player/{matchId}/continue', [GameController::class, 'continueAuthSinglePlayerMatch'])
            ->middleware('throttle:60,1');
        Route::post('/matches/single-player/{matchId}/next-game', [GameController::class, 'startNextAuthSinglePlayerMatchGame'])
            ->middleware('throttle:60,1');

        // Match routes - SPECIFIC ROUTES FIRST (before {matchId} wildcard)
        Route::get('/matches/pending', [MatchController::class, 'listPending']);
        Route::get('/matches/history', [MatchController::class, 'getHistory']);
        Route::post('/matches', [MatchController::class, 'create'])
            ->middleware('throttle:10,1'); // Limit match creation

        // Match routes with {matchId} wildcard - AFTER specific routes
        Route::get('/matches/{matchId}', [MatchController::class, 'show']);
        Route::post('/matches/{matchId}/join', [MatchController::class, 'join'])
            ->middleware('throttle:10,1'); // Lower limit for join actions
        Route::post('/matches/{matchId}/finalize', [MatchController::class, 'finalize']);

        // Daily Reward routes
        Route::get('daily-reward/options', [DailyRewardController::class, 'getOptions']);
        Route::post('daily-reward/spin', [DailyRewardController::class, 'spin']);
    });

    //Admin-only routes
    Route::middleware('can:admin-only')->group(function () {
        Route::apiResource('users', UserController::class)
            ->withTrashed(['show', 'destroy'])
            ->except(['update']);
        Route::patch('users/{user}/block', [UserController::class, 'toggleBlock']);

        Route::get('/admin/games', [GameController::class, 'adminList']);
        Route::get('/admin/matches', [MatchController::class, 'adminList']);
        Route::get('/admin/transactions', [CoinController::class, 'adminTransactions']);
    });
});
