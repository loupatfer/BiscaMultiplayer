/**
 * Game State - tracks multiplayer games with Redis persistence
 * All operations are async for Redis compatibility
 */

import * as BiscaEngine from "../services/BiscaEngine.js";
import redis, {
  setJSON,
  getJSON,
  deleteKey,
  getAllKeys,
} from "../services/redis.js";

// In-memory cache for active games (for real-time operations)
// Redis is used for persistence, but we keep a local cache for speed
const gamesCache = new Map();

// Turn timeout in milliseconds
const TURN_TIMEOUT_MS = 20000;

// Redis key prefixes
const GAME_PREFIX = "game:";
const GAME_COUNTER_KEY = "game:counter";
const PENDING_GAMES_KEY = "games:pending";

/**
 * Initialize game counter from Redis
 */
let currentGameID = 0;
const initializeCounter = async () => {
  const counter = await redis.get(GAME_COUNTER_KEY);
  currentGameID = counter ? parseInt(counter) : 0;
};
initializeCounter();

/**
 * Save game to both cache and Redis
 */
const saveGame = async (game) => {
  // Don't save timer in Redis (can't serialize functions)
  const gameToSave = { ...game, turn_timer: null };
  gamesCache.set(game.id, game);
  await setJSON(`${GAME_PREFIX}${game.id}`, gameToSave);

  // Update pending games set
  if (game.status === "pending") {
    await redis.sadd(PENDING_GAMES_KEY, game.id.toString());
  } else {
    await redis.srem(PENDING_GAMES_KEY, game.id.toString());
  }
};

/**
 * Create a new multiplayer game
 */
export const createGame = async (type, user) => {
  currentGameID = await redis.incr(GAME_COUNTER_KEY);

  const game = {
    id: currentGameID,
    type: type, // '3' or '9'
    creator: user.id,
    player1: {
      id: user.id,
      name: user.name,
      nickname: user.nickname,
    },
    player2: null,
    status: "pending", // pending, playing, ended
    currentPlayer: user.id,

    // Game state (dealt when player2 joins)
    player1_hand: [],
    player2_hand: [],
    stock: [],
    trump_card: null,
    trump_suit: null,
    current_trick: [],
    player1_tricks: [],
    player2_tricks: [],
    trick_leader: 1,

    // Results
    winner: null,
    player1_points: 0,
    player2_points: 0,
    is_draw: false,

    // Timing
    began_at: null,
    ended_at: null,
    turn_started_at: null,
    turn_timer: null,
  };

  await saveGame(game);
  console.log(`[Redis] Game ${game.id} created and saved to Redis`);
  return game;
};

/**
 * Get all pending games (for lobby)
 */
export const getGames = async () => {
  // Get pending game IDs from Redis
  const pendingIds = await redis.smembers(PENDING_GAMES_KEY);
  const games = [];

  for (const idStr of pendingIds) {
    const id = parseInt(idStr);
    let game = gamesCache.get(id);
    if (!game) {
      game = await getJSON(`${GAME_PREFIX}${id}`);
    }
    if (game && game.status === "pending") {
      games.push({
        id: game.id,
        type: game.type,
        creator: game.creator,
        player1: game.player1,
      });
    }
  }

  return games;
};

/**
 * Cancel all pending games created by a specific user
 * Used when a user joins another game
 */
export const cancelUserPendingGames = async (userID) => {
  const pendingIds = await redis.smembers(PENDING_GAMES_KEY);
  const cancelledGames = [];

  for (const idStr of pendingIds) {
    const id = parseInt(idStr);
    let game = gamesCache.get(id);
    if (!game) {
      game = await getJSON(`${GAME_PREFIX}${id}`);
    }
    // Cancel games created by this user that are still pending
    if (game && game.status === "pending" && game.creator === userID) {
      await removeGame(id);
      cancelledGames.push(id);
      console.log(
        `[Game] Auto-cancelled pending game ${id} for user ${userID}`
      );
    }
  }

  return cancelledGames;
};

/**
 * Get a specific game by ID
 */
export const getGame = async (gameID) => {
  // Try cache first
  let game = gamesCache.get(gameID);
  if (game) return game;

  // Try Redis
  game = await getJSON(`${GAME_PREFIX}${gameID}`);
  if (game) {
    gamesCache.set(gameID, game);
  }
  return game;
};

/**
 * Player 2 joins a game - deals cards and starts the game
 */
export const joinGame = async (gameID, user) => {
  const game = await getGame(gameID);
  if (!game) return null;

  game.player2 = {
    id: user.id,
    name: user.name,
    nickname: user.nickname,
  };

  // Deal cards
  const dealt = BiscaEngine.deal(game.type);
  game.player1_hand = dealt.player1_hand;
  game.player2_hand = dealt.player2_hand;
  game.stock = dealt.stock;
  game.trump_card = dealt.trump_card;
  game.trump_suit = dealt.trump_suit;

  // Start the game
  game.status = "playing";
  game.began_at = new Date();
  game.turn_started_at = Date.now();
  game.currentPlayer = game.player1.id;
  game.trick_leader = 1;

  await saveGame(game);
  console.log(`[Redis] Game ${gameID} started and saved to Redis`);
  return game;
};

/**
 * Remove a game from cache and Redis
 */
export const removeGame = async (gameID) => {
  const game = gamesCache.get(gameID);
  if (game && game.turn_timer) {
    clearTimeout(game.turn_timer);
  }
  gamesCache.delete(gameID);
  await deleteKey(`${GAME_PREFIX}${gameID}`);
  await redis.srem(PENDING_GAMES_KEY, gameID.toString());
  console.log(`[Redis] Game ${gameID} removed`);
};

/**
 * Get player number (1 or 2) from user ID
 */
export const getPlayerNumber = (game, userID) => {
  if (game.player1?.id === userID) return 1;
  if (game.player2?.id === userID) return 2;
  return null;
};

/**
 * Format game state for a specific player (hide opponent's cards)
 */
export const formatGameForPlayer = (game, playerNumber) => {
  const opponentNumber = playerNumber === 1 ? 2 : 1;
  const myHand = game[`player${playerNumber}_hand`];
  const opponentHand = game[`player${opponentNumber}_hand`];
  const myPlayer = playerNumber === 1 ? game.player1 : game.player2;
  const opponent = playerNumber === 1 ? game.player2 : game.player1;

  // Transform trick player numbers to be relative (1=me, 2=opponent)
  const transformTrick = (trick) => {
    if (!trick) return null;
    return trick.map((entry) => ({
      ...entry,
      player: entry.player === playerNumber ? 1 : 2,
    }));
  };

  // Transform last_trick_winner to be relative (1=I won, 2=opponent won)
  const relativeLastTrickWinner = game.last_trick_winner
    ? game.last_trick_winner === playerNumber
      ? 1
      : 2
    : null;

  return {
    id: game.id,
    type: game.type,
    status: game.status,
    my_hand: myHand,
    opponent_card_count: opponentHand.length,
    stock_count: game.stock.length,
    trump_card: game.trump_card,
    trump_suit: game.trump_suit,
    current_turn: game.currentPlayer === myPlayer?.id ? 1 : 2,
    is_my_turn: game.currentPlayer === myPlayer?.id,
    current_trick: transformTrick(game.current_trick),
    my_tricks_count: game[`player${playerNumber}_tricks`].length / 2,
    opponent_tricks_count: game[`player${opponentNumber}_tricks`].length / 2,
    my_points: BiscaEngine.calculatePoints(
      game[`player${playerNumber}_tricks`]
    ),
    opponent_points: BiscaEngine.calculatePoints(
      game[`player${opponentNumber}_tricks`]
    ),
    must_follow_suit: BiscaEngine.isInFinalPhase(game.stock),
    last_completed_trick: transformTrick(game.last_completed_trick),
    last_trick_winner: relativeLastTrickWinner,
    opponent: opponent,
    game_over: game.status === "ended",
    winner: game.winner,
    i_won: game.winner === myPlayer?.id,
    is_draw: game.is_draw,
  };
};

/**
 * Play a card
 */
export const playCard = async (gameID, userID, cardId) => {
  const game = await getGame(gameID);
  if (!game) return { error: "Game not found" };

  const playerNumber = getPlayerNumber(game, userID);
  if (!playerNumber) return { error: "Not a player in this game" };

  if (game.currentPlayer !== userID) {
    return { error: "Not your turn" };
  }

  const handKey = `player${playerNumber}_hand`;
  const hand = game[handKey];
  const cardIndex = hand.findIndex((c) => c.id === cardId);

  if (cardIndex === -1) {
    return { error: "Card not in hand" };
  }

  const card = hand[cardIndex];
  const leadCard =
    game.current_trick.length > 0 ? game.current_trick[0].card : null;
  const mustFollowSuit = BiscaEngine.isInFinalPhase(game.stock);

  if (!BiscaEngine.canPlayCard(card, hand, leadCard, mustFollowSuit)) {
    return { error: "Invalid card - must follow suit" };
  }

  // Remove card from hand
  hand.splice(cardIndex, 1);

  // Add to current trick
  game.current_trick.push({ player: playerNumber, card });

  // Clear turn timer
  if (game.turn_timer) {
    clearTimeout(game.turn_timer);
    game.turn_timer = null;
  }

  // Check if trick is complete
  if (game.current_trick.length === 2) {
    const result = await resolveTrick(game);
    await saveGame(game);
    return result;
  }

  // Switch turns
  game.currentPlayer = playerNumber === 1 ? game.player2.id : game.player1.id;
  game.turn_started_at = Date.now();

  await saveGame(game);
  return { game };
};

/**
 * Resolve a completed trick
 */
async function resolveTrick(game) {
  const card1Entry = game.current_trick.find(
    (t) => t.player === game.trick_leader
  );
  const card2Entry = game.current_trick.find(
    (t) => t.player !== game.trick_leader
  );

  const winner = BiscaEngine.resolveTrick(
    card1Entry.card,
    card2Entry.card,
    game.trump_suit
  );

  const trickWinner =
    winner === 1 ? game.trick_leader : game.trick_leader === 1 ? 2 : 1;
  const tricksKey = `player${trickWinner}_tricks`;

  // Add cards to winner's pile
  game[tricksKey].push(card1Entry.card, card2Entry.card);

  // Save last completed trick for display
  game.last_completed_trick = [...game.current_trick];
  game.last_trick_winner = trickWinner;

  // Clear current trick
  game.current_trick = [];

  // Draw cards if stock not empty
  if (!BiscaEngine.isInFinalPhase(game.stock)) {
    const loser = trickWinner === 1 ? 2 : 1;

    // Special case: when stock has exactly 1 card, winner draws it and loser draws the trump card
    if (game.stock.length === 1) {
      const lastStockCard = game.stock.pop();
      game[`player${trickWinner}_hand`].push(lastStockCard);
      // Loser draws the trump card
      if (game.trump_card) {
        game[`player${loser}_hand`].push(game.trump_card);
        game.trump_card = null; // Trump card has been drawn
      }
    } else {
      // Normal drawing: both players draw from stock
      const drawn = BiscaEngine.drawFromStock(game.stock);
      game.stock = drawn.stock;

      if (drawn.winner_card) {
        game[`player${trickWinner}_hand`].push(drawn.winner_card);
      }
      if (drawn.loser_card) {
        game[`player${loser}_hand`].push(drawn.loser_card);
      }
    }
  }

  // Next trick
  game.trick_leader = trickWinner;
  game.currentPlayer = trickWinner === 1 ? game.player1.id : game.player2.id;
  game.turn_started_at = Date.now();

  // Check if game is over
  if (BiscaEngine.isGameOver(game.player1_hand, game.player2_hand)) {
    return endGame(game);
  }

  return { game, trickWinner };
}

/**
 * End a game
 */
export const endGame = (game, forfeitingPlayerNumber = null) => {
  game.player1_points = BiscaEngine.calculatePoints(game.player1_tricks);
  game.player2_points = BiscaEngine.calculatePoints(game.player2_tricks);

  if (forfeitingPlayerNumber) {
    // Forfeit - opponent wins with all points
    const winnerNumber = forfeitingPlayerNumber === 1 ? 2 : 1;
    game.winner = winnerNumber === 1 ? game.player1.id : game.player2.id;
    game[`player${winnerNumber}_points`] = 120;
    game[`player${forfeitingPlayerNumber}_points`] = 0;
  } else if (game.player1_points === game.player2_points) {
    game.is_draw = true;
    game.winner = null;
  } else {
    game.winner =
      game.player1_points > game.player2_points
        ? game.player1.id
        : game.player2.id;
  }

  game.status = "ended";
  game.ended_at = new Date();
  game.forfeit = !!forfeitingPlayerNumber;

  if (game.turn_timer) {
    clearTimeout(game.turn_timer);
    game.turn_timer = null;
  }

  return {
    game,
    gameOver: true,
    winner: game.winner,
    is_draw: game.is_draw,
    player1_points: game.player1_points,
    player2_points: game.player2_points,
    forfeit: game.forfeit,
  };
};

/**
 * Handle player resignation
 */
export const resignGame = async (gameID, userID) => {
  const game = await getGame(gameID);
  if (!game) return { error: "Game not found" };

  const playerNumber = getPlayerNumber(game, userID);
  if (!playerNumber) return { error: "Not a player in this game" };

  const result = endGame(game, playerNumber);
  await saveGame(game);
  return result;
};

/**
 * Start turn timer
 */
export const startTurnTimer = (gameID, io, onTimeout) => {
  const game = gamesCache.get(gameID);
  if (!game || game.status !== "playing") return;

  // Clear existing timer
  if (game.turn_timer) {
    clearTimeout(game.turn_timer);
  }

  game.turn_timer = setTimeout(async () => {
    const playerNumber = getPlayerNumber(game, game.currentPlayer);
    const result = endGame(game, playerNumber);
    await saveGame(game);
    onTimeout(gameID, result);
  }, TURN_TIMEOUT_MS);
};

/**
 * Clear turn timer
 */
export const clearTurnTimer = (gameID) => {
  const game = gamesCache.get(gameID);
  if (game && game.turn_timer) {
    clearTimeout(game.turn_timer);
    game.turn_timer = null;
  }
};

/**
 * REDIS DEMO: Crash a game - clears from in-memory cache only
 * Redis data remains intact for recovery demonstration
 */
export const crashGame = (gameID) => {
  const game = gamesCache.get(gameID);
  if (!game) {
    return { success: false, error: "Game not in memory cache" };
  }

  // Clear timer if exists
  if (game.turn_timer) {
    clearTimeout(game.turn_timer);
  }

  // Remove from memory cache ONLY (Redis keeps the data)
  gamesCache.delete(gameID);

  console.log(
    `[Redis Demo] Game ${gameID} CRASHED - removed from memory, Redis data intact`
  );
  return {
    success: true,
    message: `Game ${gameID} crashed (memory cleared, Redis intact)`,
    gameID: gameID,
  };
};

/**
 * REDIS DEMO: Recover a game from Redis
 * Demonstrates Redis persistence after "crash"
 */
export const recoverFromRedis = async (gameID) => {
  // Check if already in cache
  if (gamesCache.has(gameID)) {
    return { success: false, error: "Game already in memory" };
  }

  // Try to recover from Redis
  const game = await getJSON(`${GAME_PREFIX}${gameID}`);

  if (!game) {
    return { success: false, error: "Game not found in Redis" };
  }

  // Restore to memory cache
  gamesCache.set(gameID, game);

  console.log(`[Redis Demo] Game ${gameID} RECOVERED from Redis!`);
  return {
    success: true,
    message: `Game ${gameID} recovered from Redis`,
    game: game,
  };
};

/**
 * REDIS DEMO: Get cache statistics
 */
export const getCacheStats = async () => {
  const keys = await getAllKeys(`${GAME_PREFIX}*`);
  const redisGameCount = keys.filter(
    (k) => !k.includes("counter") && !k.includes("pending")
  ).length;

  return {
    memoryCacheSize: gamesCache.size,
    memoryCacheKeys: Array.from(gamesCache.keys()),
    redisGameCount: redisGameCount,
  };
};
