<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\CoinPurchase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Cache;

class StatisticsController extends Controller
{

    public function getPublicStatistics()
    {
        $totalPlayers = User::where('type', 'P')->count();
        $totalGames = Game::where('status', 'Ended')->count();

        // Get online players from Redis db0 (WebSocket connection - no prefix)
        $onlinePlayers = 0;
        try {
            $onlinePlayers = Redis::connection('websocket')->scard('users:online');
        } catch (\Exception $e) {
            // Redis might not be available
        }

        $activeGames = Game::where('status', 'Playing')->count();


        $gamesByType = Game::where('status', 'Ended')
            ->select('type', DB::raw('count(*) as total'))
            ->groupBy('type')
            ->get();

        return response()->json([
            'total_players' => $totalPlayers,
            'total_games' => $totalGames,
            'active_games' => $activeGames,
            'online_players' => $onlinePlayers,
            'games_distribution' => $gamesByType,
        ]);
    }



    public function getAdminStatistics(Request $request)
    {
        // No cache - live data for active games/matches
        return $this->computeAdminStatistics();
    }

    private function computeAdminStatistics()
    {
        // ===== SUMMARY STATISTICS (fast, indexed) =====
        $totalPlayers = User::where('type', 'P')->count();
        $totalGames = Game::where('status', 'Ended')->count();
        $totalMatches = GameMatch::where('status', 'Ended')->count();
        
        $totalRevenue = 0;
        try {
            $totalRevenue = CoinPurchase::sum('euros') ?? 0;
        } catch (\Exception $e) {}

        // Get live data from Redis db0 (NOT cached - real-time)
        $onlinePlayers = 0;
        $activeGames = 0;
        $activeMatches = 0;
        try {
            $redis = Redis::connection('websocket');
            $onlinePlayers = $redis->scard('users:online');
            
            // Get all game keys and check status
            $gameKeys = $redis->keys('game:*');
            foreach ($gameKeys as $key) {
                // Skip non-game keys (counter, pending set)
                if (str_contains($key, 'counter') || str_contains($key, 'pending')) {
                    continue;
                }
                $gameData = $redis->get($key);
                if ($gameData) {
                    $game = json_decode($gameData, true);
                    // Check for 'playing' status (lowercase as stored in WebSocket)
                    if ($game && isset($game['status']) && $game['status'] === 'playing') {
                        $activeGames++;
                    }
                }
            }
            
            // Get all match keys and check status
            $matchKeys = $redis->keys('match:*');
            foreach ($matchKeys as $key) {
                if (str_contains($key, 'counter') || str_contains($key, 'pending')) {
                    continue;
                }
                $matchData = $redis->get($key);
                if ($matchData) {
                    $match = json_decode($matchData, true);
                    if ($match && isset($match['status']) && $match['status'] === 'playing') {
                        $activeMatches++;
                    }
                }
            }
            
        } catch (\Exception $e) {
            // Fallback to database if Redis fails
            $activeGames = Game::where('status', 'Playing')->count();
            $activeMatches = GameMatch::where('status', 'Playing')->count();
        }

        // ===== TIME SERIES DATA =====
        
        // Games per day (last 30 days)
        $gamesPerDay = Game::where('status', 'Ended')
            ->where('began_at', '>=', now()->subDays(30))
            ->select(DB::raw("DATE(began_at) as date"), DB::raw('count(*) as total'))
            ->groupBy('date')
            ->orderBy('date', 'asc')
            ->get();

        // Matches per day (last 30 days)
        $matchesPerDay = GameMatch::where('status', 'Ended')
            ->where('began_at', '>=', now()->subDays(30))
            ->select(DB::raw("DATE(began_at) as date"), DB::raw('count(*) as total'))
            ->groupBy('date')
            ->orderBy('date', 'asc')
            ->get();

        // New players per day (last 30 days)
        $playersPerDay = User::where('type', 'P')
            ->where('created_at', '>=', now()->subDays(30))
            ->select(DB::raw("DATE(created_at) as date"), DB::raw('count(*) as total'))
            ->groupBy('date')
            ->orderBy('date', 'asc')
            ->get();

        // Revenue per month (last 12 months)
        $revenuePerMonth = [];
        try {
            $revenuePerMonth = CoinPurchase::where('purchase_datetime', '>=', now()->subMonths(12))
                ->select(
                    DB::raw("DATE_FORMAT(purchase_datetime, '%Y-%m') as month"),
                    DB::raw('sum(euros) as total'),
                    DB::raw('count(*) as count')
                )
                ->groupBy('month')
                ->orderBy('month', 'asc')
                ->get();
        } catch (\Exception $e) {}

        // ===== BREAKDOWNS =====
        
        // Games by type
        $gamesByType = Game::where('status', 'Ended')
            ->select('type', DB::raw('count(*) as total'))
            ->groupBy('type')
            ->get();

        // Matches by type
        $matchesByType = GameMatch::where('status', 'Ended')
            ->select('type', DB::raw('count(*) as total'))
            ->groupBy('type')
            ->get();

        // Games by mode (multiplayer vs single-player)
        $multiplayerGames = Game::where('status', 'Ended')
            ->whereNotNull('player2_user_id')
            ->count();
        $singlePlayerGames = Game::where('status', 'Ended')
            ->whereNull('player2_user_id')
            ->count();

        // Purchases by payment method
        $purchasesByMethod = [];
        try {
            $purchasesByMethod = CoinPurchase::select(
                    'payment_type',
                    DB::raw('count(*) as count'),
                    DB::raw('sum(euros) as total_euros')
                )
                ->groupBy('payment_type')
                ->get();
        } catch (\Exception $e) {}

        // Activity by hour of day (optimized - uses index on began_at)
        $activityByHour = Game::where('status', 'Ended')
            ->where('began_at', '>=', now()->subDays(30))
            ->select(DB::raw("HOUR(began_at) as hour"), DB::raw('count(*) as total'))
            ->groupBy('hour')
            ->orderBy('hour')
            ->get();

        // ===== NON-ANONYMIZED DATA (ADMIN ONLY) =====
        
        // Top players by wins - OPTIMIZED: use direct aggregation instead of subqueries
        $topPlayersByWins = DB::table('games')
            ->select('users.id', 'users.nickname', 'users.name', 'users.email')
            ->selectRaw('COUNT(*) as wins')
            ->join('users', 'games.winner_user_id', '=', 'users.id')
            ->where('games.status', 'Ended')
            ->whereNotNull('games.winner_user_id')
            ->groupBy('users.id', 'users.nickname', 'users.name', 'users.email')
            ->orderByDesc('wins')
            ->limit(10)
            ->get();

        // Top spenders
        $topSpenders = [];
        try {
            $topSpenders = CoinPurchase::join('users', 'coin_purchases.user_id', '=', 'users.id')
                ->select(
                    'users.id',
                    'users.nickname',
                    'users.email',
                    DB::raw('sum(coin_purchases.euros) as total_spent'),
                    DB::raw('count(*) as purchase_count')
                )
                ->groupBy('users.id', 'users.nickname', 'users.email')
                ->orderByDesc('total_spent')
                ->limit(10)
                ->get();
        } catch (\Exception $e) {}

        // Recent purchases (last 10)
        $recentPurchases = [];
        try {
            $recentPurchases = CoinPurchase::with('user:id,nickname,email')
                ->orderByDesc('purchase_datetime')
                ->limit(10)
                ->get(['id', 'user_id', 'euros', 'payment_type', 'purchase_datetime']);
        } catch (\Exception $e) {}

        // Recent games (last 10 multiplayer)
        $recentGames = Game::with(['player1:id,nickname', 'player2:id,nickname', 'winner:id,nickname'])
            ->where('status', 'Ended')
            ->whereNotNull('player2_user_id')
            ->orderByDesc('ended_at')
            ->limit(10)
            ->get(['id', 'type', 'player1_user_id', 'player2_user_id', 'winner_user_id', 'player1_points', 'player2_points', 'is_draw', 'ended_at']);

        // Recent matches (last 10)
        $recentMatches = GameMatch::with(['player1:id,nickname', 'player2:id,nickname', 'winner:id,nickname'])
            ->where('status', 'Ended')
            ->orderByDesc('ended_at')
            ->limit(10)
            ->get(['id', 'type', 'player1_user_id', 'player2_user_id', 'winner_user_id', 'player1_marks', 'player2_marks', 'stake', 'ended_at']);

        return response()->json([
            // Summary
            'total_players' => $totalPlayers,
            'total_games' => $totalGames,
            'total_matches' => $totalMatches,
            'total_revenue' => round($totalRevenue, 2),
            'online_players' => $onlinePlayers,
            'active_games' => $activeGames,
            'active_matches' => $activeMatches,

            // Time series
            'charts' => [
                'games_per_day' => $gamesPerDay,
                'matches_per_day' => $matchesPerDay,
                'players_per_day' => $playersPerDay,
                'revenue_per_month' => $revenuePerMonth,
                'activity_by_hour' => $activityByHour,
            ],

            // Breakdowns
            'breakdowns' => [
                'games_by_type' => $gamesByType,
                'matches_by_type' => $matchesByType,
                'games_by_mode' => [
                    ['mode' => 'Multiplayer', 'total' => $multiplayerGames],
                    ['mode' => 'Single-player', 'total' => $singlePlayerGames],
                ],
                'purchases_by_method' => $purchasesByMethod,
            ],

            // Non-anonymized tables
            'tables' => [
                'top_players' => $topPlayersByWins,
                'top_spenders' => $topSpenders,
                'recent_purchases' => $recentPurchases,
                'recent_games' => $recentGames,
                'recent_matches' => $recentMatches,
            ],
        ]);
    }
}
