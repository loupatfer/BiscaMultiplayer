<?php

namespace App\Http\Controllers;

use App\Models\GameMatch;
use App\Models\Game;
use App\Models\User;
use App\Services\CoinService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MatchController extends Controller
{
    private CoinService $coinService;

    public function __construct(CoinService $coinService)
    {
        $this->coinService = $coinService;
    }

    /**
     * Get pending matches for the lobby with optional filters.
     */
    public function listPending(Request $request)
    {
        $query = GameMatch::where('status', 'Pending')
            ->whereNull('player2_user_id')
            ->with('player1:id,name,nickname,photo_avatar_filename');

        // Filter by game type
        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        // Filter by stake range
        if ($request->has('min_stake')) {
            $query->where('stake', '>=', $request->min_stake);
        }
        if ($request->has('max_stake')) {
            $query->where('stake', '<=', $request->max_stake);
        }

        // Exclude private matches (if implemented)
        if ($request->boolean('public_only', true)) {
            $query->where(function ($q) {
                $q->whereNull('custom->is_private')
                  ->orWhere('custom->is_private', false);
            });
        }

        $matches = $query->orderBy('created_at', 'desc')->paginate(20);

        return response()->json($matches);
    }

    /**
     * Create a new match.
     */
    public function create(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'type' => 'required|in:3,9',
            'stake' => 'required|integer|min:' . CoinService::MIN_MATCH_STAKE . '|max:' . CoinService::MAX_MATCH_STAKE,
            'is_private' => 'boolean',
        ]);

        // Check if user can afford the stake
        if (!$this->coinService->canAffordMatchStake($user, $validated['stake'])) {
            return response()->json([
                'error' => 'Insufficient coins. You need ' . $validated['stake'] . ' coins for this match.',
            ], 400);
        }

        $match = DB::transaction(function () use ($user, $validated) {
            $match = GameMatch::create([
                'type' => $validated['type'],
                'player1_user_id' => $user->id,
                'player2_user_id' => null,
                'status' => 'Pending',
                'stake' => $validated['stake'],
                'player1_marks' => 0,
                'player2_marks' => 0,
                'player1_points' => 0,
                'player2_points' => 0,
                'custom' => [
                    'is_private' => $validated['is_private'] ?? false,
                ],
            ]);

            // Deduct stake (always required for matches, min 3 coins)
            $this->coinService->deductMatchStake($user, $match);

            return $match;
        });

        return response()->json([
            'match' => $match,
            'invite_code' => $match->id, // Match ID is the invite code
        ], 201);
    }

    /**
     * Join a match by ID (invite code).
     */
    public function join(Request $request, $matchId)
    {
        $user = $request->user();

        $match = GameMatch::where('id', $matchId)
            ->where('status', 'Pending')
            ->whereNull('player2_user_id')
            ->first();

        if (!$match) {
            return response()->json(['error' => 'Match not found or already started'], 404);
        }

        if ($match->player1_user_id === $user->id) {
            return response()->json(['error' => 'Cannot join your own match'], 400);
        }

        // Check if user can afford the stake
        if (!$this->coinService->canAffordMatchStake($user, $match->stake)) {
            return response()->json([
                'error' => 'Insufficient coins. You need ' . $match->stake . ' coins for this match.',
            ], 400);
        }

        DB::transaction(function () use ($user, $match) {
            $match->player2_user_id = $user->id;
            $match->status = 'Playing';
            $match->began_at = now();
            $match->save();

            // Deduct stake
            if ($match->stake > 0) {
                $this->coinService->deductMatchStake($user, $match);
            }
        });

        return response()->json([
            'match' => $match->fresh()->load(['player1', 'player2']),
        ]);
    }

    /**
     * Finalize a match (called by WebSocket server).
     */
    public function finalize(Request $request, $matchId)
    {
        $validated = $request->validate([
            'winner_user_id' => 'required|exists:users,id',
            'loser_user_id' => 'required|exists:users,id',
            'player1_marks' => 'required|integer',
            'player2_marks' => 'required|integer',
            'player1_points' => 'required|integer',
            'player2_points' => 'required|integer',
            'total_time' => 'nullable|numeric',
            'is_forfeit' => 'boolean',
        ]);

        $match = GameMatch::findOrFail($matchId);

        if ($match->status !== 'Playing') {
            return response()->json(['error' => 'Match is not in progress'], 400);
        }

        $winner = User::findOrFail($validated['winner_user_id']);

        DB::transaction(function () use ($match, $winner, $validated) {
            $match->winner_user_id = $validated['winner_user_id'];
            $match->loser_user_id = $validated['loser_user_id'];
            $match->player1_marks = $validated['player1_marks'];
            $match->player2_marks = $validated['player2_marks'];
            $match->player1_points = $validated['player1_points'];
            $match->player2_points = $validated['player2_points'];
            $match->status = 'Ended';
            $match->ended_at = now();
            $match->total_time = $validated['total_time'] ?? 
                now()->diffInSeconds($match->began_at);
            $match->custom = array_merge($match->custom ?? [], [
                'is_forfeit' => $validated['is_forfeit'] ?? false,
            ]);
            $match->save();

            // Pay winner
            $this->coinService->payMatchWinner($winner, $match);
        });

        return response()->json([
            'match' => $match->fresh(),
        ]);
    }

    /**
     * Get user's match history.
     */
    public function getHistory(Request $request)
    {
        $user = $request->user();

        $matches = GameMatch::where(function ($q) use ($user) {
            $q->where('player1_user_id', $user->id)
              ->orWhere('player2_user_id', $user->id);
        })
        ->where('status', 'Ended')
        ->with(['player1:id,name,nickname', 'player2:id,name,nickname'])
        ->orderBy('ended_at', 'desc')
        ->paginate(15);

        return response()->json($matches);
    }

    /**
     * Get match details by ID.
     */
    public function show(Request $request, $matchId)
    {
        $user = $request->user();

        $match = GameMatch::with(['player1', 'player2', 'games'])
            ->findOrFail($matchId);

        // Only players in the match can view details
        if ($match->player1_user_id !== $user->id && 
            $match->player2_user_id !== $user->id &&
            $user->type !== 'A') {
            return response()->json(['error' => 'Not authorized'], 403);
        }

        return response()->json($match);
    }

    /**
     * Admin: List all matches.
     */
    public function adminList(Request $request)
    {
        $user = $request->user();

        if ($user->type !== 'A') {
            return response()->json(['error' => 'Admin access required'], 403);
        }

        $query = GameMatch::with(['player1:id,name,nickname', 'player2:id,name,nickname']);

        // Filter by status
        if ($request->has('status') && $request->status) {
            $query->where('status', $request->status);
        }

        // Filter by type
        if ($request->has('type') && $request->type) {
            $query->where('type', $request->type);
        }

        // Filter by result type (capote = 4-0, normal = not 4-0)
        if ($request->has('resultType') && $request->resultType) {
            switch ($request->resultType) {
                case 'capote':
                    $query->where(function ($q) {
                        $q->where(function ($inner) {
                            $inner->where('player1_marks', 4)->where('player2_marks', 0);
                        })->orWhere(function ($inner) {
                            $inner->where('player2_marks', 4)->where('player1_marks', 0);
                        });
                    });
                    break;
                case 'normal':
                    $query->whereNot(function ($q) {
                        $q->where(function ($inner) {
                            $inner->where('player1_marks', 4)->where('player2_marks', 0);
                        })->orWhere(function ($inner) {
                            $inner->where('player2_marks', 4)->where('player1_marks', 0);
                        });
                    });
                    break;
            }
        }

        // Filter by date range
        if ($request->has('from_date')) {
            $query->where('began_at', '>=', $request->from_date);
        }
        if ($request->has('to_date')) {
            $query->where('began_at', '<=', $request->to_date);
        }

        // Filter by forfeit status
        if ($request->has('forfeit') && $request->forfeit !== '') {
            if ($request->forfeit === 'true') {
                $query->where('custom->is_forfeit', true);
            } else {
                $query->where(function ($q) {
                    $q->whereNull('custom->is_forfeit')
                      ->orWhere('custom->is_forfeit', false);
                });
            }
        }

        $matches = $query->orderBy('began_at', 'desc')->paginate(20);

        return response()->json($matches);
    }

    /**
     * Finalize a complete match (called by WebSocket server).
     * Creates the match record and all associated games from WebSocket state.
     */
    public function finalizeCompleteMatch(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:3,9',
            'player1_user_id' => 'required|exists:users,id',
            'player2_user_id' => 'required|exists:users,id',
            'winner_user_id' => 'required|exists:users,id',
            'loser_user_id' => 'required|exists:users,id',
            'stake' => 'required|integer|min:3|max:100',
            'player1_marks' => 'required|integer|min:0|max:4',
            'player2_marks' => 'required|integer|min:0|max:4',
            'player1_points' => 'required|integer',
            'player2_points' => 'required|integer',
            'total_time' => 'nullable|numeric',
            'is_forfeit' => 'boolean',
            'games' => 'nullable|array',
            'games.*.gameNumber' => 'required|integer',
            'games.*.player1_points' => 'required|integer',
            'games.*.player2_points' => 'required|integer',
            'games.*.winner' => 'nullable',
            'games.*.is_draw' => 'boolean',
        ]);

        $player1 = User::findOrFail($validated['player1_user_id']);
        $player2 = User::findOrFail($validated['player2_user_id']);
        $winner = User::findOrFail($validated['winner_user_id']);

        $result = DB::transaction(function () use ($validated, $player1, $player2, $winner) {
            // Create the match record
            $match = GameMatch::create([
                'type' => $validated['type'],
                'player1_user_id' => $validated['player1_user_id'],
                'player2_user_id' => $validated['player2_user_id'],
                'winner_user_id' => $validated['winner_user_id'],
                'loser_user_id' => $validated['loser_user_id'],
                'status' => 'Ended',
                'stake' => $validated['stake'],
                'began_at' => now()->subSeconds($validated['total_time'] ?? 0),
                'ended_at' => now(),
                'total_time' => $validated['total_time'],
                'player1_marks' => $validated['player1_marks'],
                'player2_marks' => $validated['player2_marks'],
                'player1_points' => $validated['player1_points'],
                'player2_points' => $validated['player2_points'],
                'custom' => [
                    'is_forfeit' => $validated['is_forfeit'] ?? false,
                ],
            ]);

            // Deduct stakes from both players
            if ($validated['stake'] > 0) {
                $this->coinService->deductMatchStake($player1, $match);
                $this->coinService->deductMatchStake($player2, $match);
            }

            // Pay winner (stake * 2 - 1 commission)
            $this->coinService->payMatchWinner($winner, $match);

            // Create game records for each game in the match
            if (!empty($validated['games'])) {
                foreach ($validated['games'] as $gameData) {
                    $gameWinnerId = null;
                    $gameLoserId = null;
                    
                    if (!($gameData['is_draw'] ?? false) && $gameData['winner']) {
                        $gameWinnerId = $gameData['winner'];
                        $gameLoserId = $gameWinnerId === $validated['player1_user_id']
                            ? $validated['player2_user_id']
                            : $validated['player1_user_id'];
                    }

                    Game::create([
                        'type' => $validated['type'],
                        'player1_user_id' => $validated['player1_user_id'],
                        'player2_user_id' => $validated['player2_user_id'],
                        'is_draw' => $gameData['is_draw'] ?? false,
                        'winner_user_id' => $gameWinnerId,
                        'loser_user_id' => $gameLoserId,
                        'match_id' => $match->id,
                        'status' => 'Ended',
                        'began_at' => $match->began_at,
                        'ended_at' => $match->ended_at,
                        'player1_points' => $gameData['player1_points'],
                        'player2_points' => $gameData['player2_points'],
                    ]);
                }
            }

            return $match;
        });

        return response()->json([
            'match' => $result->fresh()->load(['player1', 'player2', 'games']),
            'message' => 'Match finalized successfully',
        ]);
    }
}
