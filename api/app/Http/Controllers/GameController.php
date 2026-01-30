<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\User;
use App\Models\CoinTransaction;
use App\Services\BiscaEngine;
use App\Services\BotPlayer;
use App\Services\CoinService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GameController extends Controller
{
    private CoinService $coinService;

    public function __construct(CoinService $coinService)
    {
        $this->coinService = $coinService;
    }

    // Cache TTL for single-player games (2 hours)
    private const SINGLE_PLAYER_CACHE_TTL = 7200;

    /**
     * Create a new single-player game vs bot.
     * Single-player games are NOT tracked in the database.
     */
    public function createSinglePlayer(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'type' => 'required|in:3,9',
        ]);

        // Deal cards
        $dealt = BiscaEngine::deal($validated['type']);
        
        // Generate unique game ID for cache
        $gameId = 'sp_' . Str::uuid()->toString();

        // Create game state in cache (not database)
        $gameState = [
            'id' => $gameId,
            'type' => $validated['type'],
            'user_id' => $user->id,
            'status' => 'Playing',
            'is_bot_game' => true,
            'began_at' => now()->toISOString(),
            'player1_hand' => $dealt['player1_hand'],
            'player2_hand' => $dealt['player2_hand'],
            'stock' => $dealt['stock'],
            'trump_card' => $dealt['trump_card'],
            'trump_suit' => $dealt['trump_suit'],
            'current_turn' => 1,
            'current_trick' => [],
            'player1_tricks' => [],
            'player2_tricks' => [],
            'trick_leader' => 1,
            'game_over' => false,
            'player1_points' => 0,
            'player2_points' => 0,
            'winner' => null,
            'is_draw' => false,
        ];

        // Store in cache
        Cache::put("game:{$gameId}", $gameState, self::SINGLE_PLAYER_CACHE_TTL);

        return response()->json([
            'game' => $this->formatCachedGameState($gameState),
        ], 201);
    }

    /**
     * Get current game state.
     */
    public function getGame(Request $request, $gameId)
    {
        $user = $request->user();
        
        // Check if it's a single-player game (cached)
        if (str_starts_with($gameId, 'sp_')) {
            $gameState = Cache::get("game:{$gameId}");
            
            if (!$gameState) {
                return response()->json(['error' => 'Game not found or expired'], 404);
            }
            
            if ($gameState['user_id'] !== $user->id) {
                return response()->json(['error' => 'Not authorized'], 403);
            }
            
            return response()->json([
                'game' => $this->formatCachedGameState($gameState),
            ]);
        }

        // Multiplayer game from database (future implementation)
        $game = Game::findOrFail($gameId);
        $playerNumber = $this->getPlayerNumber($game, $user);
        
        if ($playerNumber === null) {
            return response()->json(['error' => 'Not a player in this game'], 403);
        }

        return response()->json([
            'game' => $this->formatDbGameState($game, $playerNumber),
        ]);
    }

    /**
     * Play a card.
     */
    public function playCard(Request $request, $gameId)
    {
        $user = $request->user();

        $validated = $request->validate([
            'card_id' => 'required|string',
        ]);

        // Handle single-player games (cached)
        if (str_starts_with($gameId, 'sp_')) {
            return $this->playSinglePlayerCard($gameId, $user, $validated['card_id']);
        }

        // Multiplayer games (database) - future implementation
        return response()->json(['error' => 'Multiplayer not yet implemented'], 501);
    }

    /**
     * Play a card in a single-player game.
     */
    private function playSinglePlayerCard(string $gameId, User $user, string $cardId)
    {
        $state = Cache::get("game:{$gameId}");

        if (!$state) {
            return response()->json(['error' => 'Game not found or expired'], 404);
        }

        if ($state['user_id'] !== $user->id) {
            return response()->json(['error' => 'Not authorized'], 403);
        }

        if ($state['status'] !== 'Playing') {
            return response()->json(['error' => 'Game is not in progress'], 400);
        }

        if ($state['current_turn'] !== 1) {
            return response()->json(['error' => 'Not your turn'], 400);
        }

        // Find and validate the card
        $hand = $state['player1_hand'];
        $cardIndex = null;
        $card = null;

        foreach ($hand as $i => $c) {
            if ($c['id'] === $cardId) {
                $cardIndex = $i;
                $card = $c;
                break;
            }
        }

        if ($card === null) {
            return response()->json(['error' => 'Card not in hand'], 400);
        }

        // Check if card can be played
        $leadCard = count($state['current_trick']) > 0 ? $state['current_trick'][0]['card'] : null;
        $mustFollowSuit = BiscaEngine::isInFinalPhase($state['stock']);

        if (!BiscaEngine::canPlayCard($card, $hand, $leadCard, $mustFollowSuit)) {
            return response()->json(['error' => 'Invalid card - must follow suit'], 400);
        }

        // Remove card from hand
        array_splice($state['player1_hand'], $cardIndex, 1);

        // Add card to current trick
        $state['current_trick'][] = [
            'player' => 1,
            'card' => $card,
        ];

        // Check if trick is complete (player played second)
        if (count($state['current_trick']) === 2) {
            $state = $this->resolveCachedTrick($state);
        } else {
            // Player played first, bot needs to play
            $state['current_turn'] = 2;
            $state = $this->botPlayCached($state);
        }

        // Save state
        Cache::put("game:{$gameId}", $state, self::SINGLE_PLAYER_CACHE_TTL);

        return response()->json([
            'game' => $this->formatCachedGameState($state),
        ]);
    }

    /**
     * Continue game - bot plays its lead card when it won the last trick.
     */
    public function continueGame(Request $request, $gameId)
    {
        $user = $request->user();

        // Handle cached games only
        if (!str_starts_with($gameId, 'sp_')) {
            return response()->json(['error' => 'Invalid game type'], 400);
        }

        $state = Cache::get("game:{$gameId}");

        if (!$state) {
            return response()->json(['error' => 'Game not found or expired'], 404);
        }

        if ($state['user_id'] !== $user->id) {
            return response()->json(['error' => 'Not authorized'], 403);
        }

        if ($state['status'] !== 'Playing') {
            return response()->json(['error' => 'Game is not in progress'], 400);
        }

        // Bot should be leading (current_turn === 2 and empty trick)
        if ($state['current_turn'] !== 2 || count($state['current_trick']) > 0) {
            return response()->json(['error' => 'Not waiting for bot to lead'], 400);
        }

        // Clear last completed trick now that player has seen it
        $state['last_completed_trick'] = [];
        
        // Bot plays its lead card
        $state = $this->botPlayCached($state);

        // Save state
        Cache::put("game:{$gameId}", $state, self::SINGLE_PLAYER_CACHE_TTL);

        return response()->json([
            'game' => $this->formatCachedGameState($state),
        ]);
    }

    /**
     * Bot plays a card in cached game.
     */
    private function botPlayCached(array $state): array
    {
        $leadCard = count($state['current_trick']) > 0 ? $state['current_trick'][0]['card'] : null;
        $mustFollowSuit = BiscaEngine::isInFinalPhase($state['stock']);

        $botCard = BotPlayer::chooseCard(
            $state['player2_hand'],
            $leadCard,
            $state['trump_suit'],
            $mustFollowSuit
        );

        // Remove card from bot's hand
        $state['player2_hand'] = array_values(array_filter(
            $state['player2_hand'],
            fn($c) => $c['id'] !== $botCard['id']
        ));

        // Add card to current trick
        $state['current_trick'][] = [
            'player' => 2,
            'card' => $botCard,
        ];

        // Check if trick is complete
        if (count($state['current_trick']) === 2) {
            $state = $this->resolveCachedTrick($state);
        } else {
            // Bot played first, now player's turn
            $state['current_turn'] = 1;
        }

        return $state;
    }

    /**
     * Resolve a completed trick in cached game.
     */
    private function resolveCachedTrick(array $state): array
    {
        $trick = $state['current_trick'];
        $card1 = $trick[0]['card'];
        $card2 = $trick[1]['card'];
        $player1Played = $trick[0]['player'];
        
        // Determine winner based on who led
        if ($player1Played === $state['trick_leader']) {
            $winner = BiscaEngine::resolveTrick($card1, $card2, $state['trump_suit']);
            $trickWinner = $winner === 1 ? $player1Played : ($player1Played === 1 ? 2 : 1);
        } else {
            $winner = BiscaEngine::resolveTrick($card2, $card1, $state['trump_suit']);
            $trickWinner = $winner === 1 ? ($player1Played === 1 ? 2 : 1) : $player1Played;
        }

        // Add cards to winner's tricks
        $tricksKey = "player{$trickWinner}_tricks";
        $state[$tricksKey][] = $card1;
        $state[$tricksKey][] = $card2;

        // Save last completed trick for display
        $state['last_completed_trick'] = $state['current_trick'];
        
        // Clear current trick
        $state['current_trick'] = [];

        // Draw cards if stock not empty
        if (!BiscaEngine::isInFinalPhase($state['stock'])) {
            $drawn = BiscaEngine::drawFromStock($state['stock']);
            $state['stock'] = $drawn['stock'];

            $loser = $trickWinner === 1 ? 2 : 1;
            
            if ($drawn['winner_card']) {
                $state["player{$trickWinner}_hand"][] = $drawn['winner_card'];
            }
            if ($drawn['loser_card']) {
                $state["player{$loser}_hand"][] = $drawn['loser_card'];
            }
        }

        // Next trick: winner leads
        $state['trick_leader'] = $trickWinner;
        $state['current_turn'] = $trickWinner;
        $state['last_trick_winner'] = $trickWinner;

        // Check if game is over
        if (BiscaEngine::isGameOver($state['player1_hand'], $state['player2_hand'])) {
            $state = $this->endCachedGame($state);
        } else if ($trickWinner === 2) {
            // Bot won trick and leads next, so bot plays first
            $state = $this->botPlayCached($state);
        }

        return $state;
    }

    /**
     * End a cached game and calculate results.
     */
    private function endCachedGame(array $state): array
    {
        $player1Points = BiscaEngine::calculatePoints($state['player1_tricks']);
        $player2Points = BiscaEngine::calculatePoints($state['player2_tricks']);

        $winner = BiscaEngine::determineWinner($player1Points, $player2Points);

        $state['status'] = 'Ended';
        $state['ended_at'] = now()->toISOString();
        $state['player1_points'] = $player1Points;
        $state['player2_points'] = $player2Points;
        $state['is_draw'] = $winner === null;
        $state['winner'] = $winner;
        $state['game_over'] = true;

        return $state;
    }

    /**
     * Format cached game state for API response.
     */
    private function formatCachedGameState(array $state): array
    {
        return [
            'id' => $state['id'],
            'type' => $state['type'],
            'status' => $state['status'],
            'is_bot_game' => true,
            'began_at' => $state['began_at'],
            'ended_at' => $state['ended_at'] ?? null,
            'player1_points' => $state['player1_points'] ?? 0,
            'player2_points' => $state['player2_points'] ?? 0,
            'winner' => $state['winner'] === 1 ? $state['user_id'] : null,
            'is_draw' => $state['is_draw'] ?? false,
            
            // Game state
            'my_hand' => $state['player1_hand'],
            'opponent_card_count' => count($state['player2_hand']),
            'stock_count' => count($state['stock']),
            'trump_card' => $state['trump_card'],
            'trump_suit' => $state['trump_suit'],
            'current_turn' => $state['current_turn'],
            'is_my_turn' => $state['current_turn'] === 1,
            'current_trick' => $state['current_trick'],
            'last_completed_trick' => $state['last_completed_trick'] ?? [],
            'my_tricks_count' => count($state['player1_tricks']) / 2,
            'opponent_tricks_count' => count($state['player2_tricks']) / 2,
            'my_points' => BiscaEngine::calculatePoints($state['player1_tricks']),
            'opponent_points' => BiscaEngine::calculatePoints($state['player2_tricks']),
            'must_follow_suit' => BiscaEngine::isInFinalPhase($state['stock']),
            'game_over' => $state['game_over'] ?? false,
            'last_trick_winner' => $state['last_trick_winner'] ?? null,
        ];
    }

    /**
     * Format DB game state for API response (for multiplayer).
     */
    private function formatDbGameState(Game $game, int $playerNumber): array
    {
        $state = $game->custom ?? [];
        $opponentNumber = $playerNumber === 1 ? 2 : 1;

        return [
            'id' => $game->id,
            'type' => $game->type,
            'status' => $game->status,
            'is_bot_game' => false,
            'began_at' => $game->began_at,
            'ended_at' => $game->ended_at,
            'player1_points' => $game->player1_points,
            'player2_points' => $game->player2_points,
            'winner' => $game->winner_user_id,
            'is_draw' => $game->is_draw,
            
            // Game state
            'my_hand' => $state["player{$playerNumber}_hand"] ?? [],
            'opponent_card_count' => count($state["player{$opponentNumber}_hand"] ?? []),
            'stock_count' => count($state['stock'] ?? []),
            'trump_card' => $state['trump_card'] ?? null,
            'trump_suit' => $state['trump_suit'] ?? null,
            'current_turn' => $state['current_turn'] ?? null,
            'is_my_turn' => ($state['current_turn'] ?? null) === $playerNumber,
            'current_trick' => $state['current_trick'] ?? [],
            'my_tricks_count' => count($state["player{$playerNumber}_tricks"] ?? []) / 2,
            'opponent_tricks_count' => count($state["player{$opponentNumber}_tricks"] ?? []) / 2,
            'my_points' => BiscaEngine::calculatePoints($state["player{$playerNumber}_tricks"] ?? []),
            'opponent_points' => BiscaEngine::calculatePoints($state["player{$opponentNumber}_tricks"] ?? []),
            'must_follow_suit' => BiscaEngine::isInFinalPhase($state['stock'] ?? []),
            'game_over' => $state['game_over'] ?? false,
            'last_trick_winner' => $state['last_trick_winner'] ?? null,
        ];
    }

    /**
     * Get the player number for a user in a game.
     */
    private function getPlayerNumber(Game $game, User $user): ?int
    {
        if ($game->player1_user_id === $user->id) {
            return 1;
        }
        if ($game->player2_user_id === $user->id) {
            return 2;
        }
        return null;
    }

    /**
     * Get user's game history (multiplayer games only).
     */
    public function getHistory(Request $request)
    {
        $user = $request->user();

        $games = Game::where(function($q) use ($user) {
            $q->where('player1_user_id', $user->id)
              ->orWhere('player2_user_id', $user->id);
        })
        ->where('status', 'Ended')
        ->with(['player1:id,name,nickname', 'player2:id,name,nickname'])
        ->orderBy('ended_at', 'desc')
        ->paginate(15);

        return response()->json($games);
    }

    /**
     * Create a new multiplayer game.
     */
    public function createMultiplayer(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'type' => 'required|in:3,9',
            'is_private' => 'boolean',
            'match_id' => 'nullable|exists:matches,id',
        ]);

        // Check if user can afford entry fee (unless it's part of a match)
        if (!isset($validated['match_id']) && !$this->coinService->canAffordGame($user)) {
            return response()->json([
                'error' => 'Insufficient coins. You need ' . CoinService::GAME_ENTRY_FEE . ' coins to play.',
            ], 400);
        }

        $game = DB::transaction(function () use ($user, $validated) {
            $game = Game::create([
                'type' => $validated['type'],
                'player1_user_id' => $user->id,
                'player2_user_id' => null,
                'status' => 'Pending',
                'match_id' => $validated['match_id'] ?? null,
                'custom' => [
                    'is_private' => $validated['is_private'] ?? false,
                ],
            ]);

            // Deduct entry fee for standalone games
            if (!isset($validated['match_id'])) {
                $this->coinService->deductGameFee($user, $game);
            }

            return $game;
        });

        return response()->json([
            'game' => $game,
            'invite_code' => $game->id,
        ], 201);
    }

    /**
     * Get pending games for lobby with filters.
     */
    public function listPending(Request $request)
    {
        $query = Game::where('status', 'Pending')
            ->whereNull('player2_user_id')
            ->whereNull('match_id') // Only standalone games
            ->with('player1:id,name,nickname,photo_avatar_filename');

        // Filter by game type
        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        // Exclude private games
        if ($request->boolean('public_only', true)) {
            $query->where(function ($q) {
                $q->whereNull('custom->is_private')
                  ->orWhere('custom->is_private', false);
            });
        }

        $games = $query->orderBy('created_at', 'desc')->paginate(20);

        return response()->json($games);
    }

    /**
     * Join a pending game by ID.
     */
    public function joinGame(Request $request, $gameId)
    {
        $user = $request->user();

        $game = Game::where('id', $gameId)
            ->where('status', 'Pending')
            ->whereNull('player2_user_id')
            ->first();

        if (!$game) {
            return response()->json(['error' => 'Game not found or already started'], 404);
        }

        if ($game->player1_user_id === $user->id) {
            return response()->json(['error' => 'Cannot join your own game'], 400);
        }

        // Check if user can afford entry fee (unless it's part of a match)
        if (!$game->match_id && !$this->coinService->canAffordGame($user)) {
            return response()->json([
                'error' => 'Insufficient coins. You need ' . CoinService::GAME_ENTRY_FEE . ' coins to play.',
            ], 400);
        }

        // Deal cards for the game
        $dealt = BiscaEngine::deal($game->type);

        DB::transaction(function () use ($user, $game, $dealt) {
            $game->player2_user_id = $user->id;
            $game->status = 'Playing';
            $game->began_at = now();
            $game->custom = array_merge($game->custom ?? [], [
                'player1_hand' => $dealt['player1_hand'],
                'player2_hand' => $dealt['player2_hand'],
                'stock' => $dealt['stock'],
                'trump_card' => $dealt['trump_card'],
                'trump_suit' => $dealt['trump_suit'],
                'current_turn' => 1,
                'current_trick' => [],
                'player1_tricks' => [],
                'player2_tricks' => [],
                'trick_leader' => 1,
            ]);
            $game->save();

            // Deduct entry fee for standalone games
            if (!$game->match_id) {
                $this->coinService->deductGameFee($user, $game);
            }
        });

        return response()->json([
            'game' => $this->formatDbGameState($game->fresh(), 2),
        ]);
    }

    /**
     * Finalize a game (called by WebSocket server or for resignations).
     */
    public function finalizeGame(Request $request, $gameId)
    {
        $validated = $request->validate([
            'winner_user_id' => 'nullable|exists:users,id',
            'loser_user_id' => 'nullable|exists:users,id',
            'player1_points' => 'required|integer|min:0|max:120',
            'player2_points' => 'required|integer|min:0|max:120',
            'is_draw' => 'boolean',
            'is_forfeit' => 'boolean',
            'total_time' => 'nullable|numeric',
        ]);

        $game = Game::findOrFail($gameId);

        if ($game->status !== 'Playing') {
            return response()->json(['error' => 'Game is not in progress'], 400);
        }

        $isDraw = $validated['is_draw'] ?? ($validated['player1_points'] === $validated['player2_points']);

        DB::transaction(function () use ($game, $validated, $isDraw) {
            $game->player1_points = $validated['player1_points'];
            $game->player2_points = $validated['player2_points'];
            $game->is_draw = $isDraw;
            $game->winner_user_id = $validated['winner_user_id'];
            $game->loser_user_id = $validated['loser_user_id'];
            $game->status = 'Ended';
            $game->ended_at = now();
            $game->total_time = $validated['total_time'] ?? 
                now()->diffInSeconds($game->began_at);
            $game->custom = array_merge($game->custom ?? [], [
                'is_forfeit' => $validated['is_forfeit'] ?? false,
            ]);
            $game->save();

            // Handle payouts for standalone games only
            if (!$game->match_id) {
                if ($isDraw) {
                    $player1 = User::find($game->player1_user_id);
                    $player2 = User::find($game->player2_user_id);
                    $this->coinService->refundDraw($player1, $player2, $game);
                } elseif ($validated['winner_user_id']) {
                    $winner = User::find($validated['winner_user_id']);
                    $winnerPoints = $game->player1_user_id === $winner->id 
                        ? $validated['player1_points'] 
                        : $validated['player2_points'];
                    $this->coinService->payGameWinner($winner, $game, $winnerPoints);
                }
            }
        });

        return response()->json([
            'game' => $game->fresh(),
        ]);
    }

    /**
     * Admin: List all games.
     */
    public function adminList(Request $request)
    {
        $user = $request->user();

        if ($user->type !== 'A') {
            return response()->json(['error' => 'Admin access required'], 403);
        }

        $query = Game::with(['player1:id,name,nickname', 'player2:id,name,nickname']);

        // Filter by status
        if ($request->has('status') && $request->status) {
            $query->where('status', $request->status);
        }

        // Filter by type
        if ($request->has('type') && $request->type) {
            $query->where('type', $request->type);
        }

        // Filter by result type (capote, bandeira, normal)
        if ($request->has('resultType') && $request->resultType) {
            switch ($request->resultType) {
                case 'capote':
                    // Capote: winner has 120, loser has 0
                    $query->where(function ($q) {
                        $q->where(function ($inner) {
                            $inner->where('player1_points', 120)->where('player2_points', 0);
                        })->orWhere(function ($inner) {
                            $inner->where('player2_points', 120)->where('player1_points', 0);
                        });
                    });
                    break;
                case 'bandeira':
                    // Bandeira: winner has 90+, loser has 30- (but not capote)
                    $query->where(function ($q) {
                        $q->where(function ($inner) {
                            $inner->where('player1_points', '>=', 90)
                                  ->where('player2_points', '<=', 30)
                                  ->where(function ($notCapote) {
                                      $notCapote->whereNot(function ($capote) {
                                          $capote->where('player1_points', 120)->where('player2_points', 0);
                                      });
                                  });
                        })->orWhere(function ($inner) {
                            $inner->where('player2_points', '>=', 90)
                                  ->where('player1_points', '<=', 30)
                                  ->where(function ($notCapote) {
                                      $notCapote->whereNot(function ($capote) {
                                          $capote->where('player2_points', 120)->where('player1_points', 0);
                                      });
                                  });
                        });
                    });
                    break;
                case 'normal':
                    // Normal: not capote and not bandeira and not draw
                    $query->where(function ($q) {
                        $q->whereNot(function ($notSpecial) {
                            // Not capote
                            $notSpecial->where(function ($capote) {
                                $capote->where(function ($c1) {
                                    $c1->where('player1_points', 120)->where('player2_points', 0);
                                })->orWhere(function ($c2) {
                                    $c2->where('player2_points', 120)->where('player1_points', 0);
                                });
                            });
                        })->whereNot(function ($notBandeira) {
                            // Not bandeira
                            $notBandeira->where(function ($b1) {
                                $b1->where('player1_points', '>=', 90)->where('player2_points', '<=', 30);
                            })->orWhere(function ($b2) {
                                $b2->where('player2_points', '>=', 90)->where('player1_points', '<=', 30);
                            });
                        })->where('is_draw', false);
                    });
                    break;
                case 'draw':
                    // Draw: is_draw = true
                    $query->where('is_draw', true);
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

        $games = $query->orderBy('began_at', 'desc')->paginate(20);

        return response()->json($games);
    }

    /**
     * Finalize a completed game - called by WebSocket server when game ends.
     * Creates game record in database and handles coin transactions.
     */
    public function finalizeCompleteGame(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:3,9',
            'player1_user_id' => 'required|exists:users,id',
            'player2_user_id' => 'required|exists:users,id',
            'winner_user_id' => 'nullable|exists:users,id',
            'loser_user_id' => 'nullable|exists:users,id',
            'player1_points' => 'required|integer|min:0|max:120',
            'player2_points' => 'required|integer|min:0|max:120',
            'is_draw' => 'boolean',
            'is_forfeit' => 'boolean',
            'total_time' => 'nullable|numeric',
        ]);

        $player1 = User::findOrFail($validated['player1_user_id']);
        $player2 = User::findOrFail($validated['player2_user_id']);

        $isDraw = $validated['is_draw'] ?? ($validated['player1_points'] === $validated['player2_points']);

        $game = DB::transaction(function () use ($validated, $player1, $player2, $isDraw) {
            // Create game record
            $game = Game::create([
                'type' => $validated['type'],
                'player1_user_id' => $validated['player1_user_id'],
                'player2_user_id' => $validated['player2_user_id'],
                'winner_user_id' => $validated['winner_user_id'],
                'loser_user_id' => $validated['loser_user_id'],
                'player1_points' => $validated['player1_points'],
                'player2_points' => $validated['player2_points'],
                'is_draw' => $isDraw,
                'status' => 'Ended',
                'began_at' => now()->subSeconds($validated['total_time'] ?? 0),
                'ended_at' => now(),
                'total_time' => $validated['total_time'] ?? 0,
                'custom' => [
                    'is_forfeit' => $validated['is_forfeit'] ?? false,
                ],
            ]);

            // Deduct entry fees (2 coins each)
            $this->coinService->deductGameFee($player1, $game);
            $this->coinService->deductGameFee($player2, $game);

            // Handle payouts
            if ($isDraw) {
                $this->coinService->refundDraw($player1, $player2, $game);
            } elseif ($validated['winner_user_id']) {
                $winner = User::find($validated['winner_user_id']);
                $winnerPoints = $winner->id === $player1->id 
                    ? $validated['player1_points'] 
                    : $validated['player2_points'];
                $this->coinService->payGameWinner($winner, $game, $winnerPoints);
            }

            return $game;
        });

        return response()->json([
            'game' => $game,
            'message' => 'Game saved successfully',
        ], 201);
    }

    // ========================================================================
    // GUEST (ANONYMOUS) GAME METHODS
    // These methods allow anonymous users to play single-player games vs bot
    // Nothing is stored in the database, only in cache
    // ========================================================================

    // Cache TTL for guest games (1 hour - shorter than authenticated)
    private const GUEST_GAME_CACHE_TTL = 3600;

    /**
     * Create a new guest (anonymous) game vs bot.
     * No authentication required.
     */
    public function createGuestGame(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:3,9',
            'guest_id' => 'nullable|string|max:64', // Optional guest identifier from client
        ]);

        // Deal cards
        $dealt = BiscaEngine::deal($validated['type']);
        
        // Generate unique game ID for cache
        $gameId = 'guest_' . Str::uuid()->toString();
        
        // Use provided guest_id or generate one
        $guestId = $validated['guest_id'] ?? Str::uuid()->toString();

        // Create game state in cache (not database)
        $gameState = [
            'id' => $gameId,
            'type' => $validated['type'],
            'guest_id' => $guestId,
            'status' => 'Playing',
            'is_bot_game' => true,
            'is_guest_game' => true,
            'began_at' => now()->toISOString(),
            'player1_hand' => $dealt['player1_hand'],
            'player2_hand' => $dealt['player2_hand'],
            'stock' => $dealt['stock'],
            'trump_card' => $dealt['trump_card'],
            'trump_suit' => $dealt['trump_suit'],
            'current_turn' => 1,
            'current_trick' => [],
            'player1_tricks' => [],
            'player2_tricks' => [],
            'trick_leader' => 1,
            'game_over' => false,
            'player1_points' => 0,
            'player2_points' => 0,
            'winner' => null,
            'is_draw' => false,
        ];

        // Store in cache
        Cache::put("game:{$gameId}", $gameState, self::GUEST_GAME_CACHE_TTL);

        return response()->json([
            'game' => $this->formatGuestGameState($gameState),
            'guest_id' => $guestId,
        ], 201);
    }

    /**
     * Get guest game state.
     */
    public function getGuestGame(Request $request, $gameId)
    {
        // Validate it's a guest game
        if (!str_starts_with($gameId, 'guest_')) {
            return response()->json(['error' => 'Invalid guest game ID'], 400);
        }

        $gameState = Cache::get("game:{$gameId}");
        
        if (!$gameState) {
            return response()->json(['error' => 'Game not found or expired'], 404);
        }
        
        return response()->json([
            'game' => $this->formatGuestGameState($gameState),
        ]);
    }

    /**
     * Play a card in a guest game.
     */
    public function playGuestCard(Request $request, $gameId)
    {
        // Validate it's a guest game
        if (!str_starts_with($gameId, 'guest_')) {
            return response()->json(['error' => 'Invalid guest game ID'], 400);
        }

        $validated = $request->validate([
            'card_id' => 'required|string',
        ]);

        $state = Cache::get("game:{$gameId}");

        if (!$state) {
            return response()->json(['error' => 'Game not found or expired'], 404);
        }

        if ($state['status'] !== 'Playing') {
            return response()->json(['error' => 'Game is not in progress'], 400);
        }

        if ($state['current_turn'] !== 1) {
            return response()->json(['error' => 'Not your turn'], 400);
        }

        // Find and validate the card
        $hand = $state['player1_hand'];
        $cardIndex = null;
        $card = null;

        foreach ($hand as $i => $c) {
            if ($c['id'] === $validated['card_id']) {
                $cardIndex = $i;
                $card = $c;
                break;
            }
        }

        if ($card === null) {
            return response()->json(['error' => 'Card not in hand'], 400);
        }

        // Check if card can be played
        $leadCard = count($state['current_trick']) > 0 ? $state['current_trick'][0]['card'] : null;
        $mustFollowSuit = BiscaEngine::isInFinalPhase($state['stock']);

        if (!BiscaEngine::canPlayCard($card, $hand, $leadCard, $mustFollowSuit)) {
            return response()->json(['error' => 'Invalid card - must follow suit'], 400);
        }

        // Remove card from hand
        array_splice($state['player1_hand'], $cardIndex, 1);

        // Add card to current trick
        $state['current_trick'][] = [
            'player' => 1,
            'card' => $card,
        ];

        // Check if trick is complete (player played second)
        if (count($state['current_trick']) === 2) {
            $state = $this->resolveCachedTrick($state);
        } else {
            // Player played first, bot needs to play
            $state['current_turn'] = 2;
            $state = $this->botPlayCached($state);
        }

        // Save state
        Cache::put("game:{$gameId}", $state, self::GUEST_GAME_CACHE_TTL);

        return response()->json([
            'game' => $this->formatGuestGameState($state),
        ]);
    }

    /**
     * Continue guest game - bot plays its lead card when it won the last trick.
     */
    public function continueGuestGame(Request $request, $gameId)
    {
        // Validate it's a guest game
        if (!str_starts_with($gameId, 'guest_')) {
            return response()->json(['error' => 'Invalid guest game ID'], 400);
        }

        $state = Cache::get("game:{$gameId}");

        if (!$state) {
            return response()->json(['error' => 'Game not found or expired'], 404);
        }

        if ($state['status'] !== 'Playing') {
            return response()->json(['error' => 'Game is not in progress'], 400);
        }

        // Bot should be leading (current_turn === 2 and empty trick)
        if ($state['current_turn'] !== 2 || count($state['current_trick']) > 0) {
            return response()->json(['error' => 'Not waiting for bot to lead'], 400);
        }

        // Clear last completed trick now that player has seen it
        $state['last_completed_trick'] = [];
        
        // Bot plays its lead card
        $state = $this->botPlayCached($state);

        // Save state
        Cache::put("game:{$gameId}", $state, self::GUEST_GAME_CACHE_TTL);

        return response()->json([
            'game' => $this->formatGuestGameState($state),
        ]);
    }

    /**
     * Format guest game state for API response.
     * Similar to formatCachedGameState but without user-specific data.
     */
    private function formatGuestGameState(array $state): array
    {
        return [
            'id' => $state['id'],
            'type' => $state['type'],
            'status' => $state['status'],
            'is_bot_game' => true,
            'is_guest_game' => true,
            'began_at' => $state['began_at'],
            'ended_at' => $state['ended_at'] ?? null,
            'player1_points' => $state['player1_points'] ?? 0,
            'player2_points' => $state['player2_points'] ?? 0,
            'winner' => $state['winner'] === 1 ? 'guest' : ($state['winner'] === 2 ? 'bot' : null),
            'is_draw' => $state['is_draw'] ?? false,
            
            // Game state
            'my_hand' => $state['player1_hand'],
            'opponent_card_count' => count($state['player2_hand']),
            'stock_count' => count($state['stock']),
            'trump_card' => $state['trump_card'],
            'trump_suit' => $state['trump_suit'],
            'current_turn' => $state['current_turn'],
            'is_my_turn' => $state['current_turn'] === 1,
            'current_trick' => $state['current_trick'],
            'last_completed_trick' => $state['last_completed_trick'] ?? [],
            'my_tricks_count' => count($state['player1_tricks']) / 2,
            'opponent_tricks_count' => count($state['player2_tricks']) / 2,
            'my_points' => BiscaEngine::calculatePoints($state['player1_tricks']),
            'opponent_points' => BiscaEngine::calculatePoints($state['player2_tricks']),
            'must_follow_suit' => BiscaEngine::isInFinalPhase($state['stock']),
            'game_over' => $state['game_over'] ?? false,
            'last_trick_winner' => $state['last_trick_winner'] ?? null,
        ];
    }

    // ========================================================================
    // GUEST MATCH METHODS (First to 4 wins, no stakes)
    // ========================================================================

    private const MARKS_TO_WIN = 4;

    /**
     * Create a new guest match vs bot (first to 4 wins).
     */
    public function createGuestMatch(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:3,9',
            'guest_id' => 'nullable|string|max:64',
        ]);

        $matchId = 'guestmatch_' . Str::uuid()->toString();
        $guestId = $validated['guest_id'] ?? Str::uuid()->toString();

        // Deal first game
        $dealt = BiscaEngine::deal($validated['type']);

        $matchState = [
            'id' => $matchId,
            'type' => $validated['type'],
            'guest_id' => $guestId,
            'status' => 'Playing',
            'is_guest_match' => true,
            'began_at' => now()->toISOString(),
            'ended_at' => null,
            
            // Match scores
            'player1_marks' => 0,
            'player2_marks' => 0,
            'marks_to_win' => self::MARKS_TO_WIN,
            'match_winner' => null,
            'match_over' => false,
            
            // Games history
            'current_game_number' => 1,
            'games_history' => [],
            
            // Current game state
            'current_game' => [
                'game_number' => 1,
                'status' => 'Playing',
                'player1_hand' => $dealt['player1_hand'],
                'player2_hand' => $dealt['player2_hand'],
                'stock' => $dealt['stock'],
                'trump_card' => $dealt['trump_card'],
                'trump_suit' => $dealt['trump_suit'],
                'current_turn' => 1,
                'current_trick' => [],
                'player1_tricks' => [],
                'player2_tricks' => [],
                'trick_leader' => 1,
                'game_over' => false,
                'player1_points' => 0,
                'player2_points' => 0,
                'winner' => null,
                'is_draw' => false,
                'last_completed_trick' => [],
                'last_trick_winner' => null,
            ],
        ];

        Cache::put("match:{$matchId}", $matchState, self::GUEST_GAME_CACHE_TTL);

        return response()->json([
            'match' => $this->formatGuestMatchState($matchState),
            'guest_id' => $guestId,
        ], 201);
    }

    /**
     * Get guest match state.
     */
    public function getGuestMatch(Request $request, $matchId)
    {
        if (!str_starts_with($matchId, 'guestmatch_')) {
            return response()->json(['error' => 'Invalid guest match ID'], 400);
        }

        $state = Cache::get("match:{$matchId}");
        
        if (!$state) {
            return response()->json(['error' => 'Match not found or expired'], 404);
        }
        
        return response()->json([
            'match' => $this->formatGuestMatchState($state),
        ]);
    }

    /**
     * Play a card in a guest match.
     */
    public function playGuestMatchCard(Request $request, $matchId)
    {
        if (!str_starts_with($matchId, 'guestmatch_')) {
            return response()->json(['error' => 'Invalid guest match ID'], 400);
        }

        $validated = $request->validate([
            'card_id' => 'required|string',
        ]);

        $state = Cache::get("match:{$matchId}");

        if (!$state) {
            return response()->json(['error' => 'Match not found or expired'], 404);
        }

        if ($state['match_over']) {
            return response()->json(['error' => 'Match is already over'], 400);
        }

        $game = &$state['current_game'];

        if ($game['status'] !== 'Playing') {
            return response()->json(['error' => 'Current game is not in progress'], 400);
        }

        if ($game['current_turn'] !== 1) {
            return response()->json(['error' => 'Not your turn'], 400);
        }

        // Find and validate the card
        $hand = $game['player1_hand'];
        $cardIndex = null;
        $card = null;

        foreach ($hand as $i => $c) {
            if ($c['id'] === $validated['card_id']) {
                $cardIndex = $i;
                $card = $c;
                break;
            }
        }

        if ($card === null) {
            return response()->json(['error' => 'Card not in hand'], 400);
        }

        // Check if card can be played
        $leadCard = count($game['current_trick']) > 0 ? $game['current_trick'][0]['card'] : null;
        $mustFollowSuit = BiscaEngine::isInFinalPhase($game['stock']);

        if (!BiscaEngine::canPlayCard($card, $hand, $leadCard, $mustFollowSuit)) {
            return response()->json(['error' => 'Invalid card - must follow suit'], 400);
        }

        // Remove card from hand
        array_splice($game['player1_hand'], $cardIndex, 1);

        // Add card to current trick
        $game['current_trick'][] = [
            'player' => 1,
            'card' => $card,
        ];

        // Check if trick is complete
        if (count($game['current_trick']) === 2) {
            $state = $this->resolveGuestMatchTrick($state);
        } else {
            // Player played first, bot needs to play
            $game['current_turn'] = 2;
            $state = $this->botPlayGuestMatch($state);
        }

        Cache::put("match:{$matchId}", $state, self::GUEST_GAME_CACHE_TTL);

        return response()->json([
            'match' => $this->formatGuestMatchState($state),
        ]);
    }

    /**
     * Continue guest match - bot plays its lead card.
     */
    public function continueGuestMatch(Request $request, $matchId)
    {
        if (!str_starts_with($matchId, 'guestmatch_')) {
            return response()->json(['error' => 'Invalid guest match ID'], 400);
        }

        $state = Cache::get("match:{$matchId}");

        if (!$state) {
            return response()->json(['error' => 'Match not found or expired'], 404);
        }

        if ($state['match_over']) {
            return response()->json(['error' => 'Match is already over'], 400);
        }

        $game = &$state['current_game'];

        if ($game['status'] !== 'Playing') {
            return response()->json(['error' => 'Current game is not in progress'], 400);
        }

        if ($game['current_turn'] !== 2 || count($game['current_trick']) > 0) {
            return response()->json(['error' => 'Not waiting for bot to lead'], 400);
        }

        $game['last_completed_trick'] = [];
        $state = $this->botPlayGuestMatch($state);

        Cache::put("match:{$matchId}", $state, self::GUEST_GAME_CACHE_TTL);

        return response()->json([
            'match' => $this->formatGuestMatchState($state),
        ]);
    }

    /**
     * Start the next game in a guest match.
     */
    public function startNextGuestMatchGame(Request $request, $matchId)
    {
        if (!str_starts_with($matchId, 'guestmatch_')) {
            return response()->json(['error' => 'Invalid guest match ID'], 400);
        }

        $state = Cache::get("match:{$matchId}");

        if (!$state) {
            return response()->json(['error' => 'Match not found or expired'], 404);
        }

        if ($state['match_over']) {
            return response()->json(['error' => 'Match is already over'], 400);
        }

        if (!$state['current_game']['game_over']) {
            return response()->json(['error' => 'Current game is not over yet'], 400);
        }

        // Deal new game
        $dealt = BiscaEngine::deal($state['type']);
        $state['current_game_number']++;

        $state['current_game'] = [
            'game_number' => $state['current_game_number'],
            'status' => 'Playing',
            'player1_hand' => $dealt['player1_hand'],
            'player2_hand' => $dealt['player2_hand'],
            'stock' => $dealt['stock'],
            'trump_card' => $dealt['trump_card'],
            'trump_suit' => $dealt['trump_suit'],
            'current_turn' => 1,
            'current_trick' => [],
            'player1_tricks' => [],
            'player2_tricks' => [],
            'trick_leader' => 1,
            'game_over' => false,
            'player1_points' => 0,
            'player2_points' => 0,
            'winner' => null,
            'is_draw' => false,
            'last_completed_trick' => [],
            'last_trick_winner' => null,
        ];

        Cache::put("match:{$matchId}", $state, self::GUEST_GAME_CACHE_TTL);

        return response()->json([
            'match' => $this->formatGuestMatchState($state),
        ]);
    }

    /**
     * Bot plays a card in guest match.
     */
    private function botPlayGuestMatch(array $state): array
    {
        $game = &$state['current_game'];
        
        $leadCard = count($game['current_trick']) > 0 ? $game['current_trick'][0]['card'] : null;
        $mustFollowSuit = BiscaEngine::isInFinalPhase($game['stock']);

        $botCard = BotPlayer::chooseCard(
            $game['player2_hand'],
            $leadCard,
            $game['trump_suit'],
            $mustFollowSuit
        );

        $game['player2_hand'] = array_values(array_filter(
            $game['player2_hand'],
            fn($c) => $c['id'] !== $botCard['id']
        ));

        $game['current_trick'][] = [
            'player' => 2,
            'card' => $botCard,
        ];

        if (count($game['current_trick']) === 2) {
            $state = $this->resolveGuestMatchTrick($state);
        } else {
            $game['current_turn'] = 1;
        }

        return $state;
    }

    /**
     * Resolve a completed trick in guest match.
     */
    private function resolveGuestMatchTrick(array $state): array
    {
        $game = &$state['current_game'];
        
        $trick = $game['current_trick'];
        $card1 = $trick[0]['card'];
        $card2 = $trick[1]['card'];
        $player1Played = $trick[0]['player'];
        
        if ($player1Played === $game['trick_leader']) {
            $winner = BiscaEngine::resolveTrick($card1, $card2, $game['trump_suit']);
            $trickWinner = $winner === 1 ? $player1Played : ($player1Played === 1 ? 2 : 1);
        } else {
            $winner = BiscaEngine::resolveTrick($card2, $card1, $game['trump_suit']);
            $trickWinner = $winner === 1 ? ($player1Played === 1 ? 2 : 1) : $player1Played;
        }

        $tricksKey = "player{$trickWinner}_tricks";
        $game[$tricksKey][] = $card1;
        $game[$tricksKey][] = $card2;

        $game['last_completed_trick'] = $game['current_trick'];
        $game['current_trick'] = [];

        // Draw cards if stock not empty
        if (!BiscaEngine::isInFinalPhase($game['stock'])) {
            $drawn = BiscaEngine::drawFromStock($game['stock']);
            $game['stock'] = $drawn['stock'];

            $loser = $trickWinner === 1 ? 2 : 1;
            
            if ($drawn['winner_card']) {
                $game["player{$trickWinner}_hand"][] = $drawn['winner_card'];
            }
            if ($drawn['loser_card']) {
                $game["player{$loser}_hand"][] = $drawn['loser_card'];
            }
        }

        $game['trick_leader'] = $trickWinner;
        $game['current_turn'] = $trickWinner;
        $game['last_trick_winner'] = $trickWinner;

        // Check if game is over
        if (BiscaEngine::isGameOver($game['player1_hand'], $game['player2_hand'])) {
            $state = $this->endGuestMatchGame($state);
        } else if ($trickWinner === 2) {
            $state = $this->botPlayGuestMatch($state);
        }

        return $state;
    }

    /**
     * End the current game in a guest match.
     */
    private function endGuestMatchGame(array $state): array
    {
        $game = &$state['current_game'];
        
        $player1Points = BiscaEngine::calculatePoints($game['player1_tricks']);
        $player2Points = BiscaEngine::calculatePoints($game['player2_tricks']);

        $gameWinner = BiscaEngine::determineWinner($player1Points, $player2Points);

        $game['status'] = 'Ended';
        $game['player1_points'] = $player1Points;
        $game['player2_points'] = $player2Points;
        $game['is_draw'] = $gameWinner === null;
        $game['winner'] = $gameWinner;
        $game['game_over'] = true;

        // Add to history
        $state['games_history'][] = [
            'game_number' => $game['game_number'],
            'player1_points' => $player1Points,
            'player2_points' => $player2Points,
            'winner' => $gameWinner,
            'is_draw' => $gameWinner === null,
        ];

        // Award marks based on winner's points (no marks on draw)
        if ($gameWinner !== null) {
            $winnerPoints = $gameWinner === 1 ? $player1Points : $player2Points;
            $marksEarned = BiscaEngine::calculateMarks($winnerPoints);
            $state["player{$gameWinner}_marks"] += $marksEarned;
        }

        // Check if match is over
        if ($state['player1_marks'] >= self::MARKS_TO_WIN) {
            $state['match_over'] = true;
            $state['match_winner'] = 'guest';
            $state['status'] = 'Ended';
            $state['ended_at'] = now()->toISOString();
        } elseif ($state['player2_marks'] >= self::MARKS_TO_WIN) {
            $state['match_over'] = true;
            $state['match_winner'] = 'bot';
            $state['status'] = 'Ended';
            $state['ended_at'] = now()->toISOString();
        }

        return $state;
    }

    /**
     * Format guest match state for API response.
     */
    private function formatGuestMatchState(array $state): array
    {
        $game = $state['current_game'];
        
        return [
            'id' => $state['id'],
            'type' => $state['type'],
            'status' => $state['status'],
            'is_guest_match' => true,
            'began_at' => $state['began_at'],
            'ended_at' => $state['ended_at'],
            
            // Match scores
            'my_marks' => $state['player1_marks'],
            'opponent_marks' => $state['player2_marks'],
            'marks_to_win' => $state['marks_to_win'],
            'match_over' => $state['match_over'],
            'match_winner' => $state['match_winner'],
            
            // Games info
            'current_game_number' => $state['current_game_number'],
            'games_history' => array_map(function($g) {
                return [
                    'game_number' => $g['game_number'],
                    'my_points' => $g['player1_points'],
                    'opponent_points' => $g['player2_points'],
                    'winner' => $g['winner'] === 1 ? 'guest' : ($g['winner'] === 2 ? 'bot' : null),
                    'is_draw' => $g['is_draw'],
                ];
            }, $state['games_history']),
            
            // Current game state
            'current_game' => [
                'game_number' => $game['game_number'],
                'status' => $game['status'],
                'my_hand' => $game['player1_hand'],
                'opponent_card_count' => count($game['player2_hand']),
                'stock_count' => count($game['stock']),
                'trump_card' => $game['trump_card'],
                'trump_suit' => $game['trump_suit'],
                'current_turn' => $game['current_turn'],
                'is_my_turn' => $game['current_turn'] === 1,
                'current_trick' => $game['current_trick'],
                'last_completed_trick' => $game['last_completed_trick'] ?? [],
                'my_tricks_count' => count($game['player1_tricks']) / 2,
                'opponent_tricks_count' => count($game['player2_tricks']) / 2,
                'my_points' => BiscaEngine::calculatePoints($game['player1_tricks']),
                'opponent_points' => BiscaEngine::calculatePoints($game['player2_tricks']),
                'must_follow_suit' => BiscaEngine::isInFinalPhase($game['stock']),
                'game_over' => $game['game_over'] ?? false,
                'winner' => $game['winner'] === 1 ? 'guest' : ($game['winner'] === 2 ? 'bot' : null),
                'is_draw' => $game['is_draw'] ?? false,
                'last_trick_winner' => $game['last_trick_winner'] ?? null,
            ],
        ];
    }

    // ========================================================================
    // AUTHENTICATED SINGLE-PLAYER MATCH METHODS (First to 4 wins vs bot, no stakes)
    // ========================================================================

    /**
     * Create a new authenticated single-player match vs bot (first to 4 wins).
     */
    public function createAuthSinglePlayerMatch(Request $request)
    {
        $user = $request->user();
        
        $validated = $request->validate([
            'type' => 'required|in:3,9',
        ]);

        $matchId = 'authmatch_' . $user->id . '_' . Str::uuid()->toString();

        // Deal first game
        $dealt = BiscaEngine::deal($validated['type']);

        $matchState = [
            'id' => $matchId,
            'type' => $validated['type'],
            'user_id' => $user->id,
            'status' => 'Playing',
            'is_auth_match' => true,
            'began_at' => now()->toISOString(),
            'ended_at' => null,
            
            // Match scores
            'player1_marks' => 0,
            'player2_marks' => 0,
            'marks_to_win' => self::MARKS_TO_WIN,
            'match_winner' => null,
            'match_over' => false,
            
            // Games history
            'current_game_number' => 1,
            'games_history' => [],
            
            // Current game state
            'current_game' => [
                'game_number' => 1,
                'status' => 'Playing',
                'player1_hand' => $dealt['player1_hand'],
                'player2_hand' => $dealt['player2_hand'],
                'stock' => $dealt['stock'],
                'trump_card' => $dealt['trump_card'],
                'trump_suit' => $dealt['trump_suit'],
                'current_turn' => 1,
                'current_trick' => [],
                'player1_tricks' => [],
                'player2_tricks' => [],
                'trick_leader' => 1,
                'game_over' => false,
                'player1_points' => 0,
                'player2_points' => 0,
                'winner' => null,
                'is_draw' => false,
                'last_completed_trick' => [],
                'last_trick_winner' => null,
            ],
        ];

        Cache::put("authmatch:{$matchId}", $matchState, self::SINGLE_PLAYER_CACHE_TTL);

        return response()->json([
            'match' => $this->formatAuthMatchState($matchState),
        ], 201);
    }

    /**
     * Get authenticated single-player match state.
     */
    public function getAuthSinglePlayerMatch(Request $request, $matchId)
    {
        $user = $request->user();

        if (!str_starts_with($matchId, 'authmatch_')) {
            return response()->json(['error' => 'Invalid match ID'], 400);
        }

        $state = Cache::get("authmatch:{$matchId}");
        
        if (!$state) {
            return response()->json(['error' => 'Match not found or expired'], 404);
        }

        // Verify match belongs to user
        if ($state['user_id'] !== $user->id) {
            return response()->json(['error' => 'Match not found'], 404);
        }
        
        return response()->json([
            'match' => $this->formatAuthMatchState($state),
        ]);
    }

    /**
     * Play a card in an authenticated single-player match.
     */
    public function playAuthSinglePlayerMatchCard(Request $request, $matchId)
    {
        $user = $request->user();

        if (!str_starts_with($matchId, 'authmatch_')) {
            return response()->json(['error' => 'Invalid match ID'], 400);
        }

        $validated = $request->validate([
            'card_id' => 'required|string',
        ]);

        $state = Cache::get("authmatch:{$matchId}");

        if (!$state) {
            return response()->json(['error' => 'Match not found or expired'], 404);
        }

        // Verify match belongs to user
        if ($state['user_id'] !== $user->id) {
            return response()->json(['error' => 'Match not found'], 404);
        }

        if ($state['match_over']) {
            return response()->json(['error' => 'Match is already over'], 400);
        }

        $game = &$state['current_game'];

        if ($game['status'] !== 'Playing') {
            return response()->json(['error' => 'Current game is not in progress'], 400);
        }

        if ($game['current_turn'] !== 1) {
            return response()->json(['error' => 'Not your turn'], 400);
        }

        // Find and validate the card
        $hand = $game['player1_hand'];
        $cardIndex = null;
        $card = null;

        foreach ($hand as $i => $c) {
            if ($c['id'] === $validated['card_id']) {
                $cardIndex = $i;
                $card = $c;
                break;
            }
        }

        if ($card === null) {
            return response()->json(['error' => 'Card not in hand'], 400);
        }

        // Check must-follow-suit rule
        if (BiscaEngine::isInFinalPhase($game['stock']) && count($game['current_trick']) > 0) {
            $leadCard = $game['current_trick'][0]['card'];
            if (!BiscaEngine::canPlayCard($card, $hand, $leadCard, true)) {
                return response()->json(['error' => 'Must follow suit if possible'], 400);
            }
        }

        // Play the card
        array_splice($game['player1_hand'], $cardIndex, 1);
        $game['current_trick'][] = [
            'player' => 1,
            'card' => $card,
        ];

        // Check if trick is complete
        if (count($game['current_trick']) === 2) {
            $state = $this->resolveAuthMatchTrick($state);
        } else {
            // Bot plays
            $state = $this->botPlayAuthMatch($state);
        }

        Cache::put("authmatch:{$matchId}", $state, self::SINGLE_PLAYER_CACHE_TTL);

        return response()->json([
            'match' => $this->formatAuthMatchState($state),
        ]);
    }

    /**
     * Continue authenticated match - bot plays its lead card.
     */
    public function continueAuthSinglePlayerMatch(Request $request, $matchId)
    {
        $user = $request->user();

        if (!str_starts_with($matchId, 'authmatch_')) {
            return response()->json(['error' => 'Invalid match ID'], 400);
        }

        $state = Cache::get("authmatch:{$matchId}");

        if (!$state) {
            return response()->json(['error' => 'Match not found or expired'], 404);
        }

        // Verify match belongs to user
        if ($state['user_id'] !== $user->id) {
            return response()->json(['error' => 'Match not found'], 404);
        }

        $game = &$state['current_game'];

        if ($game['current_turn'] !== 2 || count($game['current_trick']) !== 0) {
            return response()->json(['error' => 'Bot does not need to lead'], 400);
        }

        // Bot plays lead card
        $state = $this->botPlayAuthMatch($state);

        Cache::put("authmatch:{$matchId}", $state, self::SINGLE_PLAYER_CACHE_TTL);

        return response()->json([
            'match' => $this->formatAuthMatchState($state),
        ]);
    }

    /**
     * Start next game in authenticated match.
     */
    public function startNextAuthSinglePlayerMatchGame(Request $request, $matchId)
    {
        $user = $request->user();

        if (!str_starts_with($matchId, 'authmatch_')) {
            return response()->json(['error' => 'Invalid match ID'], 400);
        }

        $state = Cache::get("authmatch:{$matchId}");

        if (!$state) {
            return response()->json(['error' => 'Match not found or expired'], 404);
        }

        // Verify match belongs to user
        if ($state['user_id'] !== $user->id) {
            return response()->json(['error' => 'Match not found'], 404);
        }

        if ($state['match_over']) {
            return response()->json(['error' => 'Match is already over'], 400);
        }

        if (!$state['current_game']['game_over']) {
            return response()->json(['error' => 'Current game is not over yet'], 400);
        }

        // Deal new game
        $dealt = BiscaEngine::deal($state['type']);
        $nextGameNumber = $state['current_game_number'] + 1;

        // Alternate who starts (loser of last game starts, or if draw keep same)
        $lastWinner = $state['current_game']['winner'];
        $newStarter = $lastWinner === 1 ? 2 : 1; // Loser starts

        $state['current_game_number'] = $nextGameNumber;
        $state['current_game'] = [
            'game_number' => $nextGameNumber,
            'status' => 'Playing',
            'player1_hand' => $dealt['player1_hand'],
            'player2_hand' => $dealt['player2_hand'],
            'stock' => $dealt['stock'],
            'trump_card' => $dealt['trump_card'],
            'trump_suit' => $dealt['trump_suit'],
            'current_turn' => $newStarter,
            'current_trick' => [],
            'player1_tricks' => [],
            'player2_tricks' => [],
            'trick_leader' => $newStarter,
            'game_over' => false,
            'player1_points' => 0,
            'player2_points' => 0,
            'winner' => null,
            'is_draw' => false,
            'last_completed_trick' => [],
            'last_trick_winner' => null,
        ];

        // If bot starts, let it play
        if ($newStarter === 2) {
            $state = $this->botPlayAuthMatch($state);
        }

        Cache::put("authmatch:{$matchId}", $state, self::SINGLE_PLAYER_CACHE_TTL);

        return response()->json([
            'match' => $this->formatAuthMatchState($state),
        ]);
    }

    /**
     * Bot plays in authenticated match.
     */
    private function botPlayAuthMatch(array $state): array
    {
        $game = &$state['current_game'];

        $leadCard = count($game['current_trick']) > 0 ? $game['current_trick'][0]['card'] : null;
        $mustFollowSuit = BiscaEngine::isInFinalPhase($game['stock']);

        $botCard = BotPlayer::chooseCard(
            $game['player2_hand'],
            $leadCard,
            $game['trump_suit'],
            $mustFollowSuit
        );

        $game['player2_hand'] = array_values(array_filter(
            $game['player2_hand'],
            fn($c) => $c['id'] !== $botCard['id']
        ));

        $game['current_trick'][] = [
            'player' => 2,
            'card' => $botCard,
        ];

        if (count($game['current_trick']) === 2) {
            $state = $this->resolveAuthMatchTrick($state);
        } else {
            $game['current_turn'] = 1;
        }

        return $state;
    }

    /**
     * Resolve a completed trick in authenticated match.
     */
    private function resolveAuthMatchTrick(array $state): array
    {
        $game = &$state['current_game'];
        
        $trick = $game['current_trick'];
        $card1 = $trick[0]['card'];
        $card2 = $trick[1]['card'];
        $player1Played = $trick[0]['player'];
        
        if ($player1Played === $game['trick_leader']) {
            $winner = BiscaEngine::resolveTrick($card1, $card2, $game['trump_suit']);
            $trickWinner = $winner === 1 ? $player1Played : ($player1Played === 1 ? 2 : 1);
        } else {
            $winner = BiscaEngine::resolveTrick($card2, $card1, $game['trump_suit']);
            $trickWinner = $winner === 1 ? ($player1Played === 1 ? 2 : 1) : $player1Played;
        }

        $tricksKey = "player{$trickWinner}_tricks";
        $game[$tricksKey][] = $card1;
        $game[$tricksKey][] = $card2;

        $game['last_completed_trick'] = $game['current_trick'];
        $game['current_trick'] = [];

        // Draw cards if stock not empty
        if (!BiscaEngine::isInFinalPhase($game['stock'])) {
            $drawn = BiscaEngine::drawFromStock($game['stock']);
            $game['stock'] = $drawn['stock'];

            $loser = $trickWinner === 1 ? 2 : 1;
            
            if ($drawn['winner_card']) {
                $game["player{$trickWinner}_hand"][] = $drawn['winner_card'];
            }
            if ($drawn['loser_card']) {
                $game["player{$loser}_hand"][] = $drawn['loser_card'];
            }
        }

        $game['trick_leader'] = $trickWinner;
        $game['current_turn'] = $trickWinner;
        $game['last_trick_winner'] = $trickWinner;

        // Check if game is over
        if (BiscaEngine::isGameOver($game['player1_hand'], $game['player2_hand'])) {
            $state = $this->endAuthMatchGame($state);
        } else if ($trickWinner === 2) {
            $state = $this->botPlayAuthMatch($state);
        }

        return $state;
    }

    /**
     * End the current game in an authenticated match.
     */
    private function endAuthMatchGame(array $state): array
    {
        $game = &$state['current_game'];
        
        $player1Points = BiscaEngine::calculatePoints($game['player1_tricks']);
        $player2Points = BiscaEngine::calculatePoints($game['player2_tricks']);

        $gameWinner = BiscaEngine::determineWinner($player1Points, $player2Points);

        $game['status'] = 'Ended';
        $game['player1_points'] = $player1Points;
        $game['player2_points'] = $player2Points;
        $game['is_draw'] = $gameWinner === null;
        $game['winner'] = $gameWinner;
        $game['game_over'] = true;

        // Add to history
        $state['games_history'][] = [
            'game_number' => $game['game_number'],
            'player1_points' => $player1Points,
            'player2_points' => $player2Points,
            'winner' => $gameWinner,
            'is_draw' => $gameWinner === null,
        ];

        // Award marks based on winner's points (no marks on draw)
        if ($gameWinner !== null) {
            $winnerPoints = $gameWinner === 1 ? $player1Points : $player2Points;
            $marksEarned = BiscaEngine::calculateMarks($winnerPoints);
            $state["player{$gameWinner}_marks"] += $marksEarned;
        }

        // Check if match is over
        if ($state['player1_marks'] >= self::MARKS_TO_WIN) {
            $state['match_over'] = true;
            $state['match_winner'] = $state['user_id'];
            $state['status'] = 'Ended';
            $state['ended_at'] = now()->toISOString();
        } elseif ($state['player2_marks'] >= self::MARKS_TO_WIN) {
            $state['match_over'] = true;
            $state['match_winner'] = 'bot';
            $state['status'] = 'Ended';
            $state['ended_at'] = now()->toISOString();
        }

        return $state;
    }

    /**
     * Format authenticated match state for API response.
     */
    private function formatAuthMatchState(array $state): array
    {
        $game = $state['current_game'];
        
        return [
            'id' => $state['id'],
            'type' => $state['type'],
            'status' => $state['status'],
            'is_bot_match' => true,
            'began_at' => $state['began_at'],
            'ended_at' => $state['ended_at'],
            
            // Match scores
            'my_marks' => $state['player1_marks'],
            'opponent_marks' => $state['player2_marks'],
            'marks_to_win' => $state['marks_to_win'],
            'match_over' => $state['match_over'],
            'i_won_match' => $state['match_winner'] === $state['user_id'],
            
            // Games info
            'current_game_number' => $state['current_game_number'],
            'games_history' => array_map(function($g) {
                return [
                    'game_number' => $g['game_number'],
                    'my_points' => $g['player1_points'],
                    'opponent_points' => $g['player2_points'],
                    'i_won' => $g['winner'] === 1,
                    'is_draw' => $g['is_draw'],
                ];
            }, $state['games_history']),
            
            // Current game state
            'current_game' => [
                'game_number' => $game['game_number'],
                'status' => $game['status'],
                'my_hand' => $game['player1_hand'],
                'opponent_card_count' => count($game['player2_hand']),
                'stock_count' => count($game['stock']),
                'trump_card' => $game['trump_card'],
                'trump_suit' => $game['trump_suit'],
                'current_turn' => $game['current_turn'],
                'is_my_turn' => $game['current_turn'] === 1,
                'current_trick' => $game['current_trick'],
                'last_completed_trick' => $game['last_completed_trick'] ?? [],
                'my_tricks_count' => count($game['player1_tricks']) / 2,
                'opponent_tricks_count' => count($game['player2_tricks']) / 2,
                'my_points' => BiscaEngine::calculatePoints($game['player1_tricks']),
                'opponent_points' => BiscaEngine::calculatePoints($game['player2_tricks']),
                'must_follow_suit' => BiscaEngine::isInFinalPhase($game['stock']),
                'game_over' => $game['game_over'] ?? false,
                'i_won_game' => $game['winner'] === 1,
                'is_draw' => $game['is_draw'] ?? false,
                'last_trick_winner' => $game['last_trick_winner'] ?? null,
            ],
        ];
    }
}
