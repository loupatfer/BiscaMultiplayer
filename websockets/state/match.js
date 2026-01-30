/**
 * Match State - tracks multiplayer matches with Redis persistence
 * A match consists of multiple games where first to 4 marks wins
 * All operations are async for Redis compatibility
 */

import * as BiscaEngine from "../services/BiscaEngine.js";
import redis, { setJSON, getJSON, deleteKey } from "../services/redis.js";

// In-memory cache for active matches
const matchesCache = new Map();

// Constants
const MARKS_TO_WIN = 4;
const MIN_STAKE = 3;
const MAX_STAKE = 100;
const PLATFORM_COMMISSION = 1;

// Redis key prefixes
const MATCH_PREFIX = "match:";
const MATCH_COUNTER_KEY = "match:counter";
const PENDING_MATCHES_KEY = "matches:pending";

/**
 * Initialize match counter from Redis
 */
let currentMatchID = 0;
const initializeCounter = async () => {
  const counter = await redis.get(MATCH_COUNTER_KEY);
  currentMatchID = counter ? parseInt(counter) : 0;
};
initializeCounter();

/**
 * Save match to both cache and Redis
 */
const saveMatch = async (match) => {
  matchesCache.set(match.id, match);
  await setJSON(`${MATCH_PREFIX}${match.id}`, match);

  // Update pending matches set
  if (match.status === "pending") {
    await redis.sadd(PENDING_MATCHES_KEY, match.id.toString());
  } else {
    await redis.srem(PENDING_MATCHES_KEY, match.id.toString());
  }
};

/**
 * Create a new multiplayer match
 * @param {string} type - Game type ('3' or '9')
 * @param {object} user - Player creating the match
 * @param {number} stake - Stake amount (3-100 coins)
 */
export const createMatch = async (type, user, stake) => {
  // Validate stake
  const validStake = Math.max(
    MIN_STAKE,
    Math.min(MAX_STAKE, parseInt(stake) || MIN_STAKE)
  );

  currentMatchID = await redis.incr(MATCH_COUNTER_KEY);

  const match = {
    id: currentMatchID,
    type: type, // '3' or '9'
    creator: user.id,
    player1: {
      id: user.id,
      name: user.name,
      nickname: user.nickname,
    },
    player2: null,
    status: "pending", // pending, playing, ended
    stake: validStake,

    // Match scores (marks = games won)
    player1_marks: 0,
    player2_marks: 0,

    // Total points across all games
    player1_total_points: 0,
    player2_total_points: 0,

    // Current game state
    currentGameNumber: 0,
    currentGame: null, // Will hold the current game state

    // Games history
    games: [],

    // Timing
    created_at: new Date().toISOString(),
    began_at: null,
    ended_at: null,

    // Winner info
    winner: null,
    winner_payout: 0,
  };

  await saveMatch(match);
  console.log(
    `[Redis] Match ${match.id} created with stake ${validStake} coins`
  );
  return match;
};

/**
 * Get all pending matches (for lobby)
 */
export const getMatches = async () => {
  const pendingIds = await redis.smembers(PENDING_MATCHES_KEY);
  const matches = [];

  for (const idStr of pendingIds) {
    const id = parseInt(idStr);
    let match = matchesCache.get(id);
    if (!match) {
      match = await getJSON(`${MATCH_PREFIX}${id}`);
    }
    if (match && match.status === "pending") {
      matches.push({
        id: match.id,
        type: match.type,
        creator: match.creator,
        player1: match.player1,
        stake: match.stake,
      });
    }
  }

  return matches;
};

/**
 * Cancel all pending matches created by a specific user
 * Used when a user joins another match
 */
export const cancelUserPendingMatches = async (userID) => {
  const pendingIds = await redis.smembers(PENDING_MATCHES_KEY);
  const cancelledMatches = [];

  for (const idStr of pendingIds) {
    const id = parseInt(idStr);
    let match = matchesCache.get(id);
    if (!match) {
      match = await getJSON(`${MATCH_PREFIX}${id}`);
    }
    // Cancel matches created by this user that are still pending
    if (match && match.status === "pending" && match.creator === userID) {
      await removeMatch(id);
      cancelledMatches.push(id);
      console.log(
        `[Match] Auto-cancelled pending match ${id} for user ${userID}`
      );
    }
  }

  return cancelledMatches;
};

/**
 * Get a specific match by ID
 */
export const getMatch = async (matchID) => {
  let match = matchesCache.get(matchID);
  if (match) return match;

  match = await getJSON(`${MATCH_PREFIX}${matchID}`);
  if (match) {
    matchesCache.set(matchID, match);
  }
  return match;
};

/**
 * Player 2 joins a match - starts the first game
 */
export const joinMatch = async (matchID, user) => {
  const match = await getMatch(matchID);
  if (!match) return null;

  match.player2 = {
    id: user.id,
    name: user.name,
    nickname: user.nickname,
  };

  // Start the match
  match.status = "playing";
  match.began_at = new Date().toISOString();

  // Start the first game
  match.currentGameNumber = 1;
  match.currentGame = createGameState(match);

  await saveMatch(match);
  console.log(
    `[Redis] Match ${matchID} started - ${match.player1.name} vs ${match.player2.name}`
  );
  return match;
};

/**
 * Create a new game state within a match
 */
function createGameState(match) {
  const dealt = BiscaEngine.deal(match.type);

  return {
    gameNumber: match.currentGameNumber,
    status: "playing",
    player1_hand: dealt.player1_hand,
    player2_hand: dealt.player2_hand,
    stock: dealt.stock,
    trump_card: dealt.trump_card,
    trump_suit: dealt.trump_suit,
    current_trick: [],
    player1_tricks: [],
    player2_tricks: [],
    trick_leader: 1,
    currentPlayer: match.player1.id, // Player 1 starts
    turn_started_at: Date.now(),
    player1_points: 0,
    player2_points: 0,
    winner: null,
    is_draw: false,
    began_at: new Date().toISOString(),
    ended_at: null,
    last_completed_trick: [],
    last_trick_winner: null,
  };
}

/**
 * Remove a match from cache and Redis
 */
export const removeMatch = async (matchID) => {
  matchesCache.delete(matchID);
  await deleteKey(`${MATCH_PREFIX}${matchID}`);
  await redis.srem(PENDING_MATCHES_KEY, matchID.toString());
  console.log(`[Redis] Match ${matchID} removed`);
};

/**
 * Get player number (1 or 2) from user ID
 */
export const getPlayerNumber = (match, userID) => {
  if (match.player1?.id === userID) return 1;
  if (match.player2?.id === userID) return 2;
  return null;
};

/**
 * Format match state for a specific player (hide opponent's cards)
 */
export const formatMatchForPlayer = (match, playerNumber) => {
  const opponentNumber = playerNumber === 1 ? 2 : 1;
  const myPlayer = playerNumber === 1 ? match.player1 : match.player2;
  const opponent = playerNumber === 1 ? match.player2 : match.player1;

  // Format current game if exists
  let currentGameFormatted = null;
  if (match.currentGame) {
    const game = match.currentGame;
    const myHand = game[`player${playerNumber}_hand`];
    const opponentHand = game[`player${opponentNumber}_hand`];

    // Transform trick player numbers to be relative
    const transformTrick = (trick) => {
      if (!trick) return null;
      return trick.map((entry) => ({
        ...entry,
        player: entry.player === playerNumber ? 1 : 2,
      }));
    };

    const relativeLastTrickWinner = game.last_trick_winner
      ? game.last_trick_winner === playerNumber
        ? 1
        : 2
      : null;

    currentGameFormatted = {
      gameNumber: game.gameNumber,
      status: game.status,
      my_hand: myHand,
      opponent_card_count: opponentHand?.length || 0,
      stock_count: game.stock?.length || 0,
      trump_card: game.trump_card,
      trump_suit: game.trump_suit,
      current_turn: game.currentPlayer === myPlayer?.id ? 1 : 2,
      is_my_turn: game.currentPlayer === myPlayer?.id,
      current_trick: transformTrick(game.current_trick),
      my_tricks_count: (game[`player${playerNumber}_tricks`]?.length || 0) / 2,
      opponent_tricks_count:
        (game[`player${opponentNumber}_tricks`]?.length || 0) / 2,
      my_points: BiscaEngine.calculatePoints(
        game[`player${playerNumber}_tricks`] || []
      ),
      opponent_points: BiscaEngine.calculatePoints(
        game[`player${opponentNumber}_tricks`] || []
      ),
      must_follow_suit: BiscaEngine.isInFinalPhase(game.stock || []),
      last_completed_trick: transformTrick(game.last_completed_trick),
      last_trick_winner: relativeLastTrickWinner,
      game_over: game.status === "ended",
      winner: game.winner,
      i_won_game: game.winner === myPlayer?.id,
      is_draw: game.is_draw,
    };
  }

  return {
    id: match.id,
    type: match.type,
    status: match.status,
    stake: match.stake,
    potential_winnings: calculatePayout(match.stake),

    // Match scores (relative)
    my_marks: match[`player${playerNumber}_marks`],
    opponent_marks: match[`player${opponentNumber}_marks`],
    marks_to_win: MARKS_TO_WIN,

    // Total points
    my_total_points: match[`player${playerNumber}_total_points`],
    opponent_total_points: match[`player${opponentNumber}_total_points`],

    // Players
    opponent: opponent,

    // Current game
    currentGameNumber: match.currentGameNumber,
    currentGame: currentGameFormatted,

    // Match result
    match_over: match.status === "ended",
    i_won_match: match.winner === myPlayer?.id,
    winner_payout: match.winner_payout,
  };
};

/**
 * Play a card in the current match game
 */
export const playCard = async (matchID, userID, cardId) => {
  const match = await getMatch(matchID);
  if (!match) return { error: "Match not found" };
  if (!match.currentGame) return { error: "No active game" };

  const playerNumber = getPlayerNumber(match, userID);
  if (!playerNumber) return { error: "Not a player in this match" };

  const game = match.currentGame;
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

  // Check if trick is complete
  if (game.current_trick.length === 2) {
    const result = resolveTrick(match);
    await saveMatch(match);
    return result;
  }

  // Switch turns
  game.currentPlayer = playerNumber === 1 ? match.player2.id : match.player1.id;
  game.turn_started_at = Date.now();

  await saveMatch(match);
  return { match };
};

/**
 * Resolve a completed trick
 */
function resolveTrick(match) {
  const game = match.currentGame;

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

    if (game.stock.length === 1) {
      const lastStockCard = game.stock.pop();
      game[`player${trickWinner}_hand`].push(lastStockCard);
      if (game.trump_card) {
        game[`player${loser}_hand`].push(game.trump_card);
        game.trump_card = null;
      }
    } else {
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
  game.currentPlayer = trickWinner === 1 ? match.player1.id : match.player2.id;
  game.turn_started_at = Date.now();

  // Check if game is over
  if (BiscaEngine.isGameOver(game.player1_hand, game.player2_hand)) {
    return endCurrentGame(match);
  }

  return { match, trickWinner };
}

/**
 * End the current game within a match
 */
function endCurrentGame(match, forfeitingPlayerNumber = null) {
  const game = match.currentGame;

  game.player1_points = BiscaEngine.calculatePoints(game.player1_tricks);
  game.player2_points = BiscaEngine.calculatePoints(game.player2_tricks);

  if (forfeitingPlayerNumber) {
    // Forfeit - opponent wins with all points
    const winnerNumber = forfeitingPlayerNumber === 1 ? 2 : 1;
    game.winner = winnerNumber === 1 ? match.player1.id : match.player2.id;
    game[`player${winnerNumber}_points`] = 120;
    game[`player${forfeitingPlayerNumber}_points`] = 0;
  } else if (game.player1_points === game.player2_points) {
    game.is_draw = true;
    game.winner = null;
  } else {
    game.winner =
      game.player1_points > game.player2_points
        ? match.player1.id
        : match.player2.id;
  }

  game.status = "ended";
  game.ended_at = new Date().toISOString();

  // Update match totals
  match.player1_total_points += game.player1_points;
  match.player2_total_points += game.player2_points;

  // Award marks to winner based on score (no marks on draw)
  // Uses BiscaEngine.calculateMarks: 61-90=1, 91-119=2, 120=4 (bandeira)
  if (!game.is_draw) {
    const winnerNumber = game.winner === match.player1.id ? 1 : 2;
    const winnerPoints = game[`player${winnerNumber}_points`];
    const marksEarned = BiscaEngine.calculateMarks(winnerPoints);

    // Cap marks at MARKS_TO_WIN to prevent exceeding 4 (e.g., 3 + 4 bandeira = 7)
    match[`player${winnerNumber}_marks`] = Math.min(
      match[`player${winnerNumber}_marks`] + marksEarned,
      MARKS_TO_WIN
    );
  }

  // Save game to history
  match.games.push({
    gameNumber: game.gameNumber,
    player1_points: game.player1_points,
    player2_points: game.player2_points,
    winner: game.winner,
    is_draw: game.is_draw,
  });

  // Check if match is over (someone reached 4 marks)
  if (
    match.player1_marks >= MARKS_TO_WIN ||
    match.player2_marks >= MARKS_TO_WIN
  ) {
    return endMatch(match);
  }

  // Start next game
  match.currentGameNumber += 1;
  match.currentGame = createGameState(match);

  return {
    match,
    gameOver: true,
    gameWinner: game.winner,
    gameDraw: game.is_draw,
    player1_game_points: game.player1_points,
    player2_game_points: game.player2_points,
    matchOver: false,
    nextGameStarted: true,
  };
}

/**
 * End the match
 */
function endMatch(match, forfeitingPlayerNumber = null) {
  if (forfeitingPlayerNumber) {
    // Forfeit - opponent wins the match
    const winnerNumber = forfeitingPlayerNumber === 1 ? 2 : 1;
    match.winner = winnerNumber === 1 ? match.player1.id : match.player2.id;
    // Set marks to winning condition
    match[`player${winnerNumber}_marks`] = MARKS_TO_WIN;
  } else {
    match.winner =
      match.player1_marks >= MARKS_TO_WIN ? match.player1.id : match.player2.id;
  }

  match.status = "ended";
  match.ended_at = new Date().toISOString();
  match.currentGame = null;
  match.winner_payout = calculatePayout(match.stake);
  match.is_forfeit = !!forfeitingPlayerNumber;

  return {
    match,
    matchOver: true,
    winner: match.winner,
    player1_marks: match.player1_marks,
    player2_marks: match.player2_marks,
    player1_total_points: match.player1_total_points,
    player2_total_points: match.player2_total_points,
    winner_payout: match.winner_payout,
    is_forfeit: match.is_forfeit,
  };
}

/**
 * Calculate payout for match winner
 * Payout = stake × 2 - 1 (platform commission)
 */
function calculatePayout(stake) {
  return stake * 2 - PLATFORM_COMMISSION;
}

/**
 * Handle match resignation - forfeit all remaining games
 */
export const resignMatch = async (matchID, userID) => {
  const match = await getMatch(matchID);
  if (!match) return { error: "Match not found" };

  const playerNumber = getPlayerNumber(match, userID);
  if (!playerNumber) return { error: "Not a player in this match" };

  // End current game if in progress (opponent gets 120 points)
  if (match.currentGame && match.currentGame.status === "playing") {
    endCurrentGame(match, playerNumber);
  }

  // End the match with forfeit
  const result = endMatch(match, playerNumber);
  await saveMatch(match);

  return result;
};

/**
 * Cancel a pending match (before player 2 joins)
 */
export const cancelMatch = async (matchID, userID) => {
  const match = await getMatch(matchID);
  if (!match) return { error: "Match not found" };

  if (match.creator !== userID) {
    return { error: "Only the creator can cancel the match" };
  }

  if (match.status !== "pending") {
    return { error: "Can only cancel pending matches" };
  }

  await removeMatch(matchID);
  return { success: true };
};

// Export constants
export { MARKS_TO_WIN, MIN_STAKE, MAX_STAKE, PLATFORM_COMMISSION };

/**
 * REDIS DEMO: Crash a match - clears from in-memory cache only
 * Redis data remains intact for recovery demonstration
 */
export const crashMatch = (matchID) => {
  const match = matchesCache.get(matchID);
  if (!match) {
    return { success: false, error: "Match not in memory cache" };
  }

  // Remove from memory cache ONLY (Redis keeps the data)
  matchesCache.delete(matchID);

  console.log(
    `[Redis Demo] Match ${matchID} CRASHED - removed from memory, Redis data intact`
  );
  return {
    success: true,
    message: `Match ${matchID} crashed (memory cleared, Redis intact)`,
    matchID: matchID,
  };
};

/**
 * REDIS DEMO: Recover a match from Redis
 * Demonstrates Redis persistence after "crash"
 */
export const recoverMatchFromRedis = async (matchID) => {
  // Check if already in cache
  if (matchesCache.has(matchID)) {
    return { success: false, error: "Match already in memory" };
  }

  // Try to recover from Redis
  const match = await getJSON(`${MATCH_PREFIX}${matchID}`);

  if (!match) {
    return { success: false, error: "Match not found in Redis" };
  }

  // Restore to memory cache
  matchesCache.set(matchID, match);

  console.log(`[Redis Demo] Match ${matchID} RECOVERED from Redis!`);
  return {
    success: true,
    message: `Match ${matchID} recovered from Redis`,
    match: match,
  };
};

/**
 * REDIS DEMO: Get match cache statistics
 */
export const getMatchCacheStats = async () => {
  const keys = await redis.keys(`${MATCH_PREFIX}*`);
  const redisMatchCount = keys.filter(
    (k) => !k.includes("counter") && !k.includes("pending")
  ).length;

  return {
    memoryCacheSize: matchesCache.size,
    memoryCacheKeys: Array.from(matchesCache.keys()),
    redisMatchCount: redisMatchCount,
  };
};
