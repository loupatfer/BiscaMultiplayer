/**
 * Match Event Handler
 * Handles multiplayer match events (first to 4 wins)
 */

import { getUser, getUserByID } from "../state/connection.js";
import {
  createMatch,
  getMatches,
  getMatch,
  joinMatch,
  removeMatch,
  playCard,
  resignMatch,
  cancelMatch,
  formatMatchForPlayer,
  getPlayerNumber,
  crashMatch,
  recoverMatchFromRedis,
  getMatchCacheStats,
  MARKS_TO_WIN,
  MIN_STAKE,
  MAX_STAKE,
  cancelUserPendingMatches,
} from "../state/match.js";
import * as ApiClient from "../services/ApiClient.js";

// Track which sockets have match handlers registered
const registeredSockets = new Set();

// Turn timeout in milliseconds
const TURN_TIMEOUT_MS = 20000;

// Active turn timers for matches
const matchTimers = new Map();

export const handleMatchEvents = (io, socket) => {
  // Prevent duplicate handler registration
  if (registeredSockets.has(socket.id)) {
    return;
  }
  registeredSockets.add(socket.id);

  // Clean up on disconnect
  socket.on("disconnect", () => {
    registeredSockets.delete(socket.id);
  });

  /**
   * Get all pending matches (lobby list)
   */
  socket.on("get-matches", async () => {
    const matches = await getMatches();
    socket.emit("matches", matches);
  });

  /**
   * Create a new match
   */
  socket.on("create-match", async (data) => {
    const user = getUser(socket.id);
    if (!user) {
      socket.emit("match-error", { error: "Not logged in" });
      return;
    }

    const type = data?.type === "9" ? "9" : "3";
    const stake = parseInt(data?.stake) || MIN_STAKE;

    // Validate stake
    if (stake < MIN_STAKE || stake > MAX_STAKE) {
      socket.emit("match-error", {
        error: `Stake must be between ${MIN_STAKE} and ${MAX_STAKE} coins`,
      });
      return;
    }

    const match = await createMatch(type, user, stake);

    // Join the match room
    socket.join(`match-${match.id}`);

    console.log(
      `[Match] ${user.name} created a new match - ID: ${match.id} (Bisca ${type}, ${stake} coins)`
    );

    // Broadcast updated matches list to all users
    const matches = await getMatches();
    io.emit("matches", matches);

    // Send match created confirmation
    socket.emit("match-created", { matchId: match.id, stake: match.stake });
  });

  /**
   * Join a match
   */
  socket.on("join-match", async (matchID) => {
    const user = getUser(socket.id);
    if (!user) {
      socket.emit("match-error", { error: "Not logged in" });
      return;
    }

    let match = await getMatch(matchID);
    if (!match) {
      socket.emit("match-error", { error: "Match not found" });
      return;
    }

    if (match.player1.id === user.id) {
      socket.emit("match-error", { error: "Cannot join your own match" });
      return;
    }

    if (match.player2) {
      socket.emit("match-error", { error: "Match already has two players" });
      return;
    }

    // Cancel any pending matches the user has created before joining another
    await cancelUserPendingMatches(user.id);

    // Join the match
    match = await joinMatch(matchID, user);

    // Join the match room
    socket.join(`match-${matchID}`);

    console.log(`[Match] User ${user.name} joined match ${matchID}`);

    // Broadcast updated matches list (match is no longer pending)
    const matches = await getMatches();
    io.emit("matches", matches);

    // Notify both players match is ready
    io.to(`match-${matchID}`).emit("match-ready", { matchId: matchID });

    // Send match state to both players
    const player1Socket = getUserByID(match.player1.id);
    const player2Socket = getUserByID(match.player2.id);

    if (player1Socket) {
      io.to(player1Socket.socketID).emit(
        "match-change",
        formatMatchForPlayer(match, 1)
      );
    }

    if (player2Socket) {
      io.to(player2Socket.socketID).emit(
        "match-change",
        formatMatchForPlayer(match, 2)
      );
    }

    // Start turn timer
    startMatchTurnTimer(matchID, io);
  });

  /**
   * Play a card in match
   */
  socket.on("match-play-card", async (matchID, cardId) => {
    const user = getUser(socket.id);
    if (!user) {
      socket.emit("match-error", { error: "Not logged in" });
      return;
    }

    const match = await getMatch(matchID);
    if (!match) {
      socket.emit("match-error", { error: "Match not found" });
      return;
    }

    const result = await playCard(matchID, user.id, cardId);

    if (result.error) {
      socket.emit("match-error", { error: result.error });
      return;
    }

    // Clear turn timer
    clearMatchTurnTimer(matchID);

    // Send updated match state to both players
    const player1Socket = getUserByID(match.player1.id);
    const player2Socket = getUserByID(match.player2.id);

    if (player1Socket) {
      io.to(player1Socket.socketID).emit(
        "match-change",
        formatMatchForPlayer(match, 1)
      );
    }
    if (player2Socket) {
      io.to(player2Socket.socketID).emit(
        "match-change",
        formatMatchForPlayer(match, 2)
      );
    }

    // If match is over, save to database
    if (result.matchOver) {
      console.log(`[Match] Match ${matchID} ended - Winner: ${match.winner}`);
      await saveMatchToDatabase(match);
      // Remove match after a delay
      setTimeout(() => removeMatch(matchID), 120000);
    } else {
      // Start timer for next turn
      startMatchTurnTimer(matchID, io);
    }
  });

  /**
   * Get current match state
   */
  socket.on("get-match", async (matchID) => {
    const user = getUser(socket.id);
    if (!user) {
      socket.emit("match-error", { error: "Not logged in" });
      return;
    }

    const match = await getMatch(matchID);
    if (!match) {
      socket.emit("match-error", { error: "Match not found" });
      return;
    }

    const playerNumber = getPlayerNumber(match, user.id);
    if (!playerNumber) {
      socket.emit("match-error", { error: "Not a player in this match" });
      return;
    }

    socket.emit("match-change", formatMatchForPlayer(match, playerNumber));
  });

  /**
   * Resign from match (forfeit all remaining games)
   */
  socket.on("resign-match", async (matchID) => {
    const user = getUser(socket.id);
    if (!user) {
      socket.emit("match-error", { error: "Not logged in" });
      return;
    }

    const match = await getMatch(matchID);
    if (!match) {
      socket.emit("match-error", { error: "Match not found" });
      return;
    }

    const result = await resignMatch(matchID, user.id);

    if (result.error) {
      socket.emit("match-error", { error: result.error });
      return;
    }

    console.log(`[Match] User ${user.name} resigned from match ${matchID}`);

    // Clear turn timer
    clearMatchTurnTimer(matchID);

    // Send final match state to both players
    const player1Socket = getUserByID(match.player1.id);
    const player2Socket = getUserByID(match.player2.id);

    if (player1Socket) {
      io.to(player1Socket.socketID).emit(
        "match-change",
        formatMatchForPlayer(match, 1)
      );
    }
    if (player2Socket) {
      io.to(player2Socket.socketID).emit(
        "match-change",
        formatMatchForPlayer(match, 2)
      );
    }

    // Save to database
    await saveMatchToDatabase(match);

    // Remove match after a delay
    setTimeout(() => removeMatch(matchID), 120000);
  });

  /**
   * Cancel a pending match
   */
  socket.on("cancel-match", async (matchID) => {
    const user = getUser(socket.id);
    if (!user) return;

    const result = await cancelMatch(matchID, user.id);
    if (result.error) {
      socket.emit("match-error", { error: result.error });
      return;
    }

    socket.leave(`match-${matchID}`);

    console.log(`[Match] User ${user.name} cancelled match ${matchID}`);

    // Broadcast updated matches list
    const matches = await getMatches();
    io.emit("matches", matches);

    // Notify creator their match was cancelled
    socket.emit("match-cancelled", { matchId: matchID });
  });

  // ============================================
  // REDIS DEMO: Crash & Recover functionality
  // ============================================

  /**
   * REDIS DEMO: Crash a match - clears from memory only
   */
  socket.on("crash-match", (matchID) => {
    console.log(`[Redis Demo] Crash requested for match ${matchID}`);

    // Clear turn timer to prevent forfeit during demo
    clearMatchTurnTimer(matchID);

    const result = crashMatch(matchID);

    if (result.success) {
      io.to(`match-${matchID}`).emit("match-crashed", {
        matchID: matchID,
        message:
          "Server simulou crash! Dados em memória perdidos, Redis intacto.",
      });
    }

    socket.emit("match-crash-result", result);
  });

  /**
   * REDIS DEMO: Recover a match from Redis
   */
  socket.on("recover-match", async (matchID) => {
    console.log(`[Redis Demo] Recover requested for match ${matchID}`);
    const result = await recoverMatchFromRedis(matchID);

    if (result.success && result.match) {
      socket.join(`match-${matchID}`);

      io.to(`match-${matchID}`).emit("match-recovered", {
        matchID: matchID,
        message: "Match recuperado do Redis com sucesso!",
      });

      const match = result.match;
      const user = getUser(socket.id);
      if (user) {
        const playerNumber = getPlayerNumber(match, user.id);
        if (playerNumber) {
          socket.emit(
            "match-change",
            formatMatchForPlayer(match, playerNumber)
          );
        }
      }
    }

    socket.emit("match-recover-result", result);
  });

  /**
   * REDIS DEMO: Get match cache statistics
   */
  socket.on("get-match-cache-stats", async () => {
    const stats = await getMatchCacheStats();
    socket.emit("match-cache-stats", stats);
  });
};

/**
 * Start turn timer for a match
 */
function startMatchTurnTimer(matchID, io) {
  // Clear existing timer
  clearMatchTurnTimer(matchID);

  matchTimers.set(
    matchID,
    setTimeout(async () => {
      const match = await getMatch(matchID);
      if (!match || match.status !== "playing" || !match.currentGame) return;

      console.log(`[Match] Turn timeout in match ${matchID}`);

      // Determine who timed out (current player loses)
      const currentPlayerNum = getPlayerNumber(
        match,
        match.currentGame.currentPlayer
      );
      const result = await resignMatch(
        matchID,
        match.currentGame.currentPlayer
      );

      // Send final state to both players
      const player1Socket = getUserByID(match.player1.id);
      const player2Socket = getUserByID(match.player2.id);

      if (player1Socket) {
        io?.to(player1Socket.socketID).emit(
          "match-change",
          formatMatchForPlayer(match, 1)
        );
      }
      if (player2Socket) {
        io?.to(player2Socket.socketID).emit(
          "match-change",
          formatMatchForPlayer(match, 2)
        );
      }

      // Save to database
      await saveMatchToDatabase(match);

      // Remove match after a delay
      setTimeout(() => removeMatch(matchID), 120000);
    }, TURN_TIMEOUT_MS)
  );
}

/**
 * Clear turn timer for a match
 */
function clearMatchTurnTimer(matchID) {
  if (matchTimers.has(matchID)) {
    clearTimeout(matchTimers.get(matchID));
    matchTimers.delete(matchID);
  }
}

/**
 * Save completed match to database
 */
async function saveMatchToDatabase(match) {
  const payload = {
    type: match.type,
    player1_user_id: match.player1.id,
    player2_user_id: match.player2.id,
    winner_user_id: match.winner,
    loser_user_id:
      match.winner === match.player1.id ? match.player2.id : match.player1.id,
    stake: match.stake,
    player1_marks: match.player1_marks,
    player2_marks: match.player2_marks,
    player1_points: match.player1_total_points,
    player2_points: match.player2_total_points,
    is_forfeit: match.is_forfeit || false,
    total_time:
      match.ended_at && match.began_at
        ? (new Date(match.ended_at) - new Date(match.began_at)) / 1000
        : 0,
    games: match.games,
  };

  console.log(
    `[Match] Saving match ${match.id} to database with payload:`,
    JSON.stringify(payload)
  );

  try {
    const result = await ApiClient.apiRequest(
      "POST",
      "/matches/finalize-complete",
      payload
    );

    if (result.error) {
      console.error(
        `[Match] API error saving match ${match.id}:`,
        result.error,
        result.status
      );
      return;
    }

    console.log(`[Match] Match ${match.id} saved to database successfully`);
  } catch (error) {
    console.error(
      `[Match] Exception saving match ${match.id} to database:`,
      error
    );
  }
}
