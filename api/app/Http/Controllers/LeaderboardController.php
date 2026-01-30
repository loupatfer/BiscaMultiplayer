<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameMatch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LeaderboardController extends Controller
{
    /**
     * Get global leaderboard - public endpoint.
     * Returns top players by game wins and match wins.
     */
    public function getGlobalLeaderboard(Request $request)
    {
        $type = $request->query('type', 'games'); // 'games' or 'matches'
        $variant = $request->query('variant'); // '3' or '9' or null for all
        $limit = min((int) $request->query('limit', 10), 50);

        if ($type === 'matches') {
            return $this->getMatchLeaderboard($variant, $limit);
        }

        return $this->getGameLeaderboard($variant, $limit);
    }

    /**
     * Get game wins leaderboard.
     */
    private function getGameLeaderboard($variant, $limit)
    {
        $query = Game::query()
            ->select('winner_user_id', DB::raw('COUNT(*) as wins'))
            ->whereNotNull('winner_user_id')
            ->whereNotNull('player2_user_id') // Multiplayer only
            ->where('status', 'Ended');

        if ($variant) {
            $query->where('type', $variant);
        }

        $rankings = $query
            ->groupBy('winner_user_id')
            ->orderByDesc('wins')
            ->orderBy(DB::raw('MIN(ended_at)')) // Earlier achiever ranks higher on ties
            ->limit($limit)
            ->get();

        // Get user details
        $userIds = $rankings->pluck('winner_user_id');
        $users = User::whereIn('id', $userIds)
            ->select('id', 'nickname', 'name')
            ->get()
            ->keyBy('id');

        $result = $rankings->map(function ($row, $index) use ($users) {
            $user = $users->get($row->winner_user_id);
            return [
                'rank' => $index + 1,
                'user_id' => $row->winner_user_id,
                'nickname' => $user?->nickname ?? $user?->name ?? 'Unknown',
                'wins' => $row->wins,
            ];
        });

        return response()->json([
            'type' => 'games',
            'leaderboard' => $result,
        ]);
    }

    /**
     * Get match wins leaderboard.
     */
    private function getMatchLeaderboard($variant, $limit)
    {
        $query = GameMatch::query()
            ->select('winner_user_id', DB::raw('COUNT(*) as wins'))
            ->whereNotNull('winner_user_id')
            ->where('status', 'Ended');

        if ($variant) {
            $query->where('type', $variant);
        }

        $rankings = $query
            ->groupBy('winner_user_id')
            ->orderByDesc('wins')
            ->orderBy(DB::raw('MIN(ended_at)')) // Earlier achiever ranks higher on ties
            ->limit($limit)
            ->get();

        // Get user details
        $userIds = $rankings->pluck('winner_user_id');
        $users = User::whereIn('id', $userIds)
            ->select('id', 'nickname', 'name')
            ->get()
            ->keyBy('id');

        $result = $rankings->map(function ($row, $index) use ($users) {
            $user = $users->get($row->winner_user_id);
            return [
                'rank' => $index + 1,
                'user_id' => $row->winner_user_id,
                'nickname' => $user?->nickname ?? $user?->name ?? 'Unknown',
                'wins' => $row->wins,
            ];
        });

        return response()->json([
            'type' => 'matches',
            'leaderboard' => $result,
        ]);
    }

    /**
     * Get personal stats for authenticated user.
     */
    public function getPlayerStats(Request $request)
    {
        $user = $request->user();

        // Game stats
        $gameStats = $this->calculateGameStats($user->id);

        // Match stats
        $matchStats = $this->calculateMatchStats($user->id);

        return response()->json([
            'games' => $gameStats,
            'matches' => $matchStats,
        ]);
    }

    /**
     * Calculate game statistics for a user.
     */
    private function calculateGameStats($userId)
    {
        $baseQuery = Game::query()
            ->whereNotNull('player2_user_id') // Multiplayer only
            ->where('status', 'Ended')
            ->where(function ($q) use ($userId) {
                $q->where('player1_user_id', $userId)
                  ->orWhere('player2_user_id', $userId);
            });

        $total = (clone $baseQuery)->count();
        $wins = (clone $baseQuery)->where('winner_user_id', $userId)->count();
        $losses = (clone $baseQuery)->where('loser_user_id', $userId)->count();
        $draws = (clone $baseQuery)->where('is_draw', true)->count();

        // Capotes (winner has 120, loser has 0)
        $capotes = Game::query()
            ->whereNotNull('player2_user_id')
            ->where('status', 'Ended')
            ->where('winner_user_id', $userId)
            ->where(function ($q) use ($userId) {
                $q->where(function ($inner) use ($userId) {
                    $inner->where('player1_user_id', $userId)
                          ->where('player1_points', 120)
                          ->where('player2_points', 0);
                })->orWhere(function ($inner) use ($userId) {
                    $inner->where('player2_user_id', $userId)
                          ->where('player2_points', 120)
                          ->where('player1_points', 0);
                });
            })
            ->count();

        // Bandeiras (winner has 90+, loser has <=30, but NOT capotes which are 120-0)
        $bandeiras = Game::query()
            ->whereNotNull('player2_user_id')
            ->where('status', 'Ended')
            ->where('winner_user_id', $userId)
            ->where(function ($q) use ($userId) {
                $q->where(function ($inner) use ($userId) {
                    $inner->where('player1_user_id', $userId)
                          ->where('player1_points', '>=', 90)
                          ->where('player2_points', '<=', 30)
                          // Exclude capotes (120-0)
                          ->whereNot(function ($cap) {
                              $cap->where('player1_points', 120)
                                  ->where('player2_points', 0);
                          });
                })->orWhere(function ($inner) use ($userId) {
                    $inner->where('player2_user_id', $userId)
                          ->where('player2_points', '>=', 90)
                          ->where('player1_points', '<=', 30)
                          // Exclude capotes (120-0)
                          ->whereNot(function ($cap) {
                              $cap->where('player2_points', 120)
                                  ->where('player1_points', 0);
                          });
                });
            })
            ->count();

        // Stats by variant
        $byVariant = [];
        foreach (['3', '9'] as $variant) {
            $variantQuery = Game::query()
                ->whereNotNull('player2_user_id')
                ->where('status', 'Ended')
                ->where('type', $variant)
                ->where(function ($q) use ($userId) {
                    $q->where('player1_user_id', $userId)
                      ->orWhere('player2_user_id', $userId);
                });

            $byVariant[$variant] = [
                'total' => (clone $variantQuery)->count(),
                'wins' => (clone $variantQuery)->where('winner_user_id', $userId)->count(),
            ];
        }

        return [
            'total' => $total,
            'wins' => $wins,
            'losses' => $losses,
            'draws' => $draws,
            'capotes' => $capotes,
            'bandeiras' => $bandeiras,
            'by_variant' => $byVariant,
        ];
    }

    /**
     * Calculate match statistics for a user.
     */
    private function calculateMatchStats($userId)
    {
        $baseQuery = GameMatch::query()
            ->where('status', 'Ended')
            ->where(function ($q) use ($userId) {
                $q->where('player1_user_id', $userId)
                  ->orWhere('player2_user_id', $userId);
            });

        $total = (clone $baseQuery)->count();
        $wins = (clone $baseQuery)->where('winner_user_id', $userId)->count();
        $losses = (clone $baseQuery)->where('loser_user_id', $userId)->count();

        // Match capotes (4-0)
        $capotes = GameMatch::query()
            ->where('status', 'Ended')
            ->where('winner_user_id', $userId)
            ->where(function ($q) use ($userId) {
                $q->where(function ($inner) use ($userId) {
                    $inner->where('player1_user_id', $userId)
                          ->where('player1_marks', 4)
                          ->where('player2_marks', 0);
                })->orWhere(function ($inner) use ($userId) {
                    $inner->where('player2_user_id', $userId)
                          ->where('player2_marks', 4)
                          ->where('player1_marks', 0);
                });
            })
            ->count();

        // Stats by variant
        $byVariant = [];
        foreach (['3', '9'] as $variant) {
            $variantQuery = GameMatch::query()
                ->where('status', 'Ended')
                ->where('type', $variant)
                ->where(function ($q) use ($userId) {
                    $q->where('player1_user_id', $userId)
                      ->orWhere('player2_user_id', $userId);
                });

            $byVariant[$variant] = [
                'total' => (clone $variantQuery)->count(),
                'wins' => (clone $variantQuery)->where('winner_user_id', $userId)->count(),
            ];
        }

        return [
            'total' => $total,
            'wins' => $wins,
            'losses' => $losses,
            'capotes' => $capotes,
            'by_variant' => $byVariant,
        ];
    }
}
