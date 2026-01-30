/**
 * Game Event Handler
 * Following professor's pattern for multiplayer games
 * Updated for async Redis operations
 */

import { getUser, getUserByID } from "../state/connection.js";
import {
  createGame,
  getGames,
  getGame,
  joinGame,
  removeGame,
  playCard,
  resignGame,
  formatGameForPlayer,
  getPlayerNumber,
  startTurnTimer,
  clearTurnTimer,
  endGame,
  crashGame,
  recoverFromRedis,
  getCacheStats,
  cancelUserPendingGames,
} from "../state/game.js";
import * as ApiClient from "../services/ApiClient.js";

// Track which sockets have handlers registered
const registeredSockets = new Set();

export const handleGameEvents = (io, socket) => {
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
   * Get all pending games (lobby list)
   */
  socket.on("get-games", async () => {
    const games = await getGames();
    socket.emit("games", games);
  });

  /**
   * Create a new game
   */
  socket.on("create-game", async (type) => {
    const user = getUser(socket.id);
    if (!user) {
      socket.emit("game-error", { error: "Not logged in" });
      return;
    }

    const gameType = type === "9" ? "9" : "3";
    const game = await createGame(gameType, user);

    // Join the game room
    socket.join(`game-${game.id}`);

    console.log(
      `[Game] ${user.name} created a new game - ID: ${game.id} (Bisca ${gameType})`
    );

    // Broadcast updated games list to all users
    const games = await getGames();
    io.emit("games", games);

    // Send game created confirmation
    socket.emit("game-created", { gameId: game.id });
  });

  /**
   * Join a game
   */
  socket.on("join-game", async (gameID) => {
    const user = getUser(socket.id);
    if (!user) {
      socket.emit("game-error", { error: "Not logged in" });
      return;
    }

    let game = await getGame(gameID);
    if (!game) {
      socket.emit("game-error", { error: "Game not found" });
      return;
    }

    if (game.player1.id === user.id) {
      socket.emit("game-error", { error: "Cannot join your own game" });
      return;
    }

    if (game.player2) {
      socket.emit("game-error", { error: "Game already has two players" });
      return;
    }

    // Cancel any pending games the user has created before joining another
    await cancelUserPendingGames(user.id);

    // Join the game
    game = await joinGame(gameID, user);

    // Join the game room
    socket.join(`game-${gameID}`);

    console.log(`[Game] User ${user.name} joined game ${gameID}`);

    // Broadcast updated games list (game is no longer pending)
    const games = await getGames();
    io.emit("games", games);

    // Notify both players game is ready
    io.to(`game-${gameID}`).emit("game-ready", { gameId: gameID });

    // Send game state to both players
    const player1Socket = getUserByID(game.player1.id);
    const player2Socket = getUserByID(game.player2.id);

    console.log(
      `[Game] player1Socket found: ${!!player1Socket}, player2Socket found: ${!!player2Socket}`
    );

    if (player1Socket) {
      console.log(
        `[Game] Sending game-change to player1 socket: ${player1Socket.socketID}`
      );
      io.to(player1Socket.socketID).emit(
        "game-change",
        formatGameForPlayer(game, 1)
      );
    } else {
      console.warn(
        `[Game] WARNING: Could not find socket for player1 (${game.player1.id})`
      );
    }

    if (player2Socket) {
      console.log(
        `[Game] Sending game-change to player2 socket: ${player2Socket.socketID}`
      );
      io.to(player2Socket.socketID).emit(
        "game-change",
        formatGameForPlayer(game, 2)
      );
    } else {
      console.warn(
        `[Game] WARNING: Could not find socket for player2 (${game.player2.id})`
      );
    }

    // Start turn timer
    startTurnTimer(gameID, io, handleTimeout);
  });

  /**
   * Play a card
   */
  socket.on("play-card", async (gameID, cardId) => {
    const user = getUser(socket.id);
    if (!user) {
      socket.emit("game-error", { error: "Not logged in" });
      return;
    }

    const game = await getGame(gameID);
    if (!game) {
      socket.emit("game-error", { error: "Game not found" });
      return;
    }

    const result = await playCard(gameID, user.id, cardId);

    if (result.error) {
      socket.emit("game-error", { error: result.error });
      return;
    }

    // Send updated game state to both players
    const player1Socket = getUserByID(game.player1.id);
    const player2Socket = getUserByID(game.player2.id);

    if (player1Socket) {
      io.to(player1Socket.socketID).emit(
        "game-change",
        formatGameForPlayer(game, 1)
      );
    }
    if (player2Socket) {
      io.to(player2Socket.socketID).emit(
        "game-change",
        formatGameForPlayer(game, 2)
      );
    }

    // If game is over, save to database
    if (result.gameOver) {
      saveGameToDatabase(game);
      // Remove game after a delay
      setTimeout(() => removeGame(gameID), 60000);
    } else {
      // Start timer for next turn
      startTurnTimer(gameID, io, handleTimeout);
    }
  });

  /**
   * Get current game state
   */
  socket.on("get-game", async (gameID) => {
    const user = getUser(socket.id);
    if (!user) {
      socket.emit("game-error", { error: "Not logged in" });
      return;
    }

    const game = await getGame(gameID);
    if (!game) {
      socket.emit("game-error", { error: "Game not found" });
      return;
    }

    const playerNumber = getPlayerNumber(game, user.id);
    if (!playerNumber) {
      socket.emit("game-error", { error: "Not a player in this game" });
      return;
    }

    socket.emit("game-change", formatGameForPlayer(game, playerNumber));
  });

  /**
   * Resign from game
   */
  socket.on("resign-game", async (gameID) => {
    const user = getUser(socket.id);
    if (!user) {
      socket.emit("game-error", { error: "Not logged in" });
      return;
    }

    const game = await getGame(gameID);
    if (!game) {
      socket.emit("game-error", { error: "Game not found" });
      return;
    }

    const result = await resignGame(gameID, user.id);

    if (result.error) {
      socket.emit("game-error", { error: result.error });
      return;
    }

    console.log(`[Game] User ${user.name} resigned from game ${gameID}`);

    // Send final game state to both players
    const player1Socket = getUserByID(game.player1.id);
    const player2Socket = getUserByID(game.player2.id);

    if (player1Socket) {
      io.to(player1Socket.socketID).emit(
        "game-change",
        formatGameForPlayer(game, 1)
      );
    }
    if (player2Socket) {
      io.to(player2Socket.socketID).emit(
        "game-change",
        formatGameForPlayer(game, 2)
      );
    }

    // Save to database
    saveGameToDatabase(game);

    // Remove game after a delay
    setTimeout(() => removeGame(gameID), 60000);
  });

  /**
   * Cancel a pending game
   */
  socket.on("cancel-game", async (gameID) => {
    const user = getUser(socket.id);
    if (!user) return;

    const game = await getGame(gameID);
    if (!game) return;

    if (game.creator !== user.id) return;
    if (game.status !== "pending") return;

    await removeGame(gameID);
    socket.leave(`game-${gameID}`);

    console.log(`[Game] User ${user.name} cancelled game ${gameID}`);

    // Broadcast updated games list
    const games = await getGames();
    io.emit("games", games);
  });

  // ============================================
  // REDIS DEMO: Crash & Recover functionality
  // ============================================

  /**
   * REDIS DEMO: Crash a game - clears from memory only
   * Simulates server crash - Redis data persists
   */
  socket.on("crash-game", (gameID) => {
    console.log(`[Redis Demo] Crash requested for game ${gameID}`);

    // Clear turn timer to prevent forfeit during demo
    clearTurnTimer(gameID);

    const result = crashGame(gameID);

    if (result.success) {
      // Notify all clients in the game room that game "crashed"
      io.to(`game-${gameID}`).emit("game-crashed", {
        gameID: gameID,
        message:
          "Server simulou crash! Dados em memória perdidos, Redis intacto.",
      });
    }

    socket.emit("crash-result", result);
  });

  /**
   * REDIS DEMO: Recover a game from Redis
   * Demonstrates Redis persistence
   */
  socket.on("recover-game", async (gameID) => {
    console.log(`[Redis Demo] Recover requested for game ${gameID}`);
    const result = await recoverFromRedis(gameID);

    if (result.success && result.game) {
      // Re-join the room
      socket.join(`game-${gameID}`);

      // Notify all clients that game is recovered
      io.to(`game-${gameID}`).emit("game-recovered", {
        gameID: gameID,
        message: "Jogo recuperado do Redis com sucesso!",
      });

      // Send game state to requesting client
      const game = result.game;
      const user = getUser(socket.id);
      if (user) {
        const playerNumber = getPlayerNumber(game, user.id);
        if (playerNumber) {
          socket.emit("game-change", formatGameForPlayer(game, playerNumber));
        }
      }
    }

    socket.emit("recover-result", result);
  });

  /**
   * REDIS DEMO: Get cache statistics
   */
  socket.on("get-cache-stats", async () => {
    const stats = await getCacheStats();
    socket.emit("cache-stats", stats);
  });
};

/**
 * Handle turn timeout
 */
async function handleTimeout(gameID, result) {
  const game = await getGame(gameID);
  if (!game) return;

  console.log(`[Game] Game ${gameID} ended due to timeout`);

  const io = global.io; // Access global io instance

  // Send final state to both players
  const player1Socket = getUserByID(game.player1.id);
  const player2Socket = getUserByID(game.player2.id);

  if (player1Socket) {
    io?.to(player1Socket.socketID).emit(
      "game-change",
      formatGameForPlayer(game, 1)
    );
  }
  if (player2Socket) {
    io?.to(player2Socket.socketID).emit(
      "game-change",
      formatGameForPlayer(game, 2)
    );
  }

  // Save to database
  saveGameToDatabase(game);

  // Remove game after a delay
  setTimeout(() => removeGame(gameID), 60000);
}

/**
 * Save completed game to database
 */
async function saveGameToDatabase(game) {
  const payload = {
    type: game.type,
    player1_user_id: game.player1.id,
    player2_user_id: game.player2.id,
    winner_user_id: game.winner,
    loser_user_id:
      game.winner === game.player1.id
        ? game.player2.id
        : game.winner === game.player2.id
        ? game.player1.id
        : null,
    player1_points: game.player1_points,
    player2_points: game.player2_points,
    is_draw: game.is_draw || false,
    is_forfeit: game.forfeit || false,
    total_time:
      game.ended_at && game.began_at
        ? (new Date(game.ended_at) - new Date(game.began_at)) / 1000
        : 0,
  };

  console.log(
    `[Game] Saving game ${game.id} to database with payload:`,
    JSON.stringify(payload)
  );

  try {
    const result = await ApiClient.apiRequest(
      "POST",
      "/games/finalize-complete",
      payload
    );

    // Check for API error response
    if (result.error) {
      console.error(
        `[Game] API error saving game ${game.id}:`,
        result.error,
        result.status
      );
      return;
    }

    console.log(`[Game] Game ${game.id} saved to database successfully`);
  } catch (error) {
    console.error(
      `[Game] Exception saving game ${game.id} to database:`,
      error
    );
  }
}
