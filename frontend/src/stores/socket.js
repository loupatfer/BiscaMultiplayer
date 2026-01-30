/**
 * Socket Store - WebSocket connection lifecycle management
 * Socket connects on login, disconnects on logout
 */
import { defineStore } from 'pinia'
import { inject, ref } from 'vue'
import { useAuthStore } from './auth'
import { useGameStore } from './game'
import { useMatchStore } from './match'

export const useSocketStore = defineStore('socket', () => {
  const socket = inject('socket')
  const authStore = useAuthStore()
  const gameStore = useGameStore()
  const matchStore = useMatchStore()

  const joined = ref(false)
  const connected = ref(false)
  let listenersSetup = false

  // Callback for when game is ready (set by lobby to navigate)
  let onGameReadyCallback = null
  // Callback for when match is ready (set by lobby to navigate)
  let onMatchReadyCallback = null

  /**
   * Set callback for game ready event
   */
  const setOnGameReady = (callback) => {
    onGameReadyCallback = callback
  }

  /**
   * Set callback for match ready event
   */
  const setOnMatchReady = (callback) => {
    onMatchReadyCallback = callback
  }

  /**
   * Connect to WebSocket server - call this on login
   */
  const connect = () => {
    if (!socket) {
      console.error('[Socket] No socket available')
      return
    }
    if (socket.connected) {
      console.log('[Socket] Already connected')
      return
    }

    console.log('[Socket] Connecting to server...')
    socket.connect()
  }

  /**
   * Disconnect from WebSocket server - call this on logout
   */
  const disconnect = () => {
    if (!socket) return

    console.log('[Socket] Disconnecting from server...')
    socket.emit('leave')
    socket.disconnect()
    joined.value = false
    connected.value = false
    gameStore.clearMultiplayerGame()
  }

  /**
   * Emit join event when user logs in
   */
  const emitJoin = (user) => {
    if (!socket) {
      console.error('[Socket] No socket available')
      return
    }
    if (!user) {
      console.error('[Socket] No user provided to join')
      return
    }
    if (joined.value) {
      console.log('[Socket] Already joined, skipping')
      return
    }

    console.log(`[Socket] Joining Server as ${user.name}`)
    socket.emit('join', user)
    joined.value = true
  }

  /**
   * Emit leave event when user logs out
   */
  const emitLeave = () => {
    if (!socket) return

    socket.emit('leave')
    console.log(`[Socket] Leaving Server`)
    joined.value = false
  }

  /**
   * Get games list from server
   */
  const emitGetGames = () => {
    if (!socket) return
    console.log('[Socket] Requesting games list')
    socket.emit('get-games')
  }

  /**
   * Create a new game
   */
  const emitCreateGame = (type) => {
    if (!socket) {
      console.error('[Socket] No socket available')
      return
    }
    if (!authStore.currentUser) {
      console.error('[Socket] You must be logged in to create a game')
      return
    }
    console.log(`[Socket] Creating game type ${type}`)
    socket.emit('create-game', type)
  }

  /**
   * Join a game
   */
  const emitJoinGame = (gameId) => {
    if (!socket) return
    console.log(`[Socket] Joining Game ${gameId}`)
    socket.emit('join-game', gameId)
  }

  /**
   * Play a card
   */
  const emitPlayCard = (gameId, cardId) => {
    if (!socket) return
    socket.emit('play-card', gameId, cardId)
  }

  /**
   * Get current game state
   */
  const emitGetGame = (gameId) => {
    if (!socket) return
    socket.emit('get-game', gameId)
  }

  /**
   * Resign from game
   */
  const emitResignGame = (gameId) => {
    if (!socket) return
    socket.emit('resign-game', gameId)
  }

  /**
   * Cancel a pending game
   */
  const emitCancelGame = (gameId) => {
    if (!socket) return
    socket.emit('cancel-game', gameId)
  }

  // ===== REDIS DEMO EVENTS =====

  /**
   * REDIS DEMO: Crash a game (clear from memory)
   */
  const emitCrashGame = (gameId) => {
    if (!socket) return
    console.log(`[Socket] [Redis Demo] Crashing game ${gameId}`)
    socket.emit('crash-game', gameId)
  }

  /**
   * REDIS DEMO: Recover a game from Redis
   */
  const emitRecoverGame = (gameId) => {
    if (!socket) return
    console.log(`[Socket] [Redis Demo] Recovering game ${gameId}`)
    socket.emit('recover-game', gameId)
  }

  // ===== MATCH EVENTS =====

  /**
   * Get matches list from server
   */
  const emitGetMatches = () => {
    if (!socket) return
    console.log('[Socket] Requesting matches list')
    socket.emit('get-matches')
  }

  /**
   * Create a new match
   */
  const emitCreateMatch = (type, stake) => {
    if (!socket) {
      console.error('[Socket] No socket available')
      return
    }
    if (!authStore.currentUser) {
      console.error('[Socket] You must be logged in to create a match')
      return
    }
    console.log(`[Socket] Creating match type ${type} with stake ${stake}`)
    socket.emit('create-match', { type, stake })
  }

  /**
   * Join a match
   */
  const emitJoinMatch = (matchId) => {
    if (!socket) return
    console.log(`[Socket] Joining Match ${matchId}`)
    socket.emit('join-match', matchId)
  }

  /**
   * Play a card in match
   */
  const emitMatchPlayCard = (matchId, cardId) => {
    if (!socket) return
    socket.emit('match-play-card', matchId, cardId)
  }

  /**
   * Get current match state
   */
  const emitGetMatch = (matchId) => {
    if (!socket) return
    socket.emit('get-match', matchId)
  }

  /**
   * Resign from match (forfeit all remaining games)
   */
  const emitResignMatch = (matchId) => {
    if (!socket) return
    socket.emit('resign-match', matchId)
  }

  /**
   * Cancel a pending match
   */
  const emitCancelMatch = (matchId) => {
    if (!socket) return
    socket.emit('cancel-match', matchId)
  }

  // ===== REDIS DEMO EVENTS FOR MATCHES =====

  /**
   * REDIS DEMO: Crash a match (clear from memory)
   */
  const emitCrashMatch = (matchId) => {
    if (!socket) return
    console.log(`[Socket] [Redis Demo] Crashing match ${matchId}`)
    socket.emit('crash-match', matchId)
  }

  /**
   * REDIS DEMO: Recover a match from Redis
   */
  const emitRecoverMatch = (matchId) => {
    if (!socket) return
    console.log(`[Socket] [Redis Demo] Recovering match ${matchId}`)
    socket.emit('recover-match', matchId)
  }

  /**
   * Initialize socket listeners - call this once from App.vue
   */
  const initialize = () => {
    if (!socket) {
      console.error('[Socket] No socket available')
      return
    }

    if (listenersSetup) {
      console.log('[Socket] Already initialized')
      return
    }

    listenersSetup = true
    console.log('[Socket] Setting up socket listeners')

    // Connection events
    socket.on('connect', () => {
      console.log(`[Socket] Connected -- ${socket.id}`)
      connected.value = true
      // Auto-join if logged in
      if (authStore.isLoggedIn && !joined.value) {
        emitJoin(authStore.currentUser)
      }
    })

    socket.on('disconnect', () => {
      joined.value = false
      connected.value = false
      console.log(`[Socket] Disconnected`)
    })

    // Game events
    socket.on('games', (games) => {
      console.log(`[Socket] Received games list | count: ${games.length}`)
      gameStore.setGames(games)
    })

    socket.on('game-created', (data) => {
      console.log(`[Socket] Game created | ID: ${data.gameId}`)
      gameStore.setCreatedGameId(data.gameId)
    })

    socket.on('game-ready', (data) => {
      console.log(`[Socket] Game ready | ID: ${data.gameId}`)
      gameStore.setGameReady(data.gameId)
      // Navigation will happen when game-change arrives with the actual game state
    })

    socket.on('game-change', (game) => {
      console.log(`[Socket] Game change received | ID: ${game.id}`)
      gameStore.setMultiplayerGame(game)

      // If we were waiting for game to be ready, navigate now that we have the state
      if (gameStore.gameReady === game.id && onGameReadyCallback) {
        console.log(`[Socket] Game ready and state received, navigating to game ${game.id}`)
        onGameReadyCallback(game.id)
        gameStore.setGameReady(null) // Clear after navigating
      }
    })

    socket.on('game-error', (data) => {
      console.error(`[Socket] Game error: ${data.error}`)
      gameStore.setGameError(data.error)
    })

    // ===== REDIS DEMO SOCKET EVENTS =====
    socket.on('game-crashed', (data) => {
      console.log(`[Socket] [Redis Demo] Game crashed: ${data.gameID}`)
      gameStore.setGameCrashed(true)
    })

    socket.on('game-recovered', (data) => {
      console.log(`[Socket] [Redis Demo] Game recovered: ${data.gameID}`)
      gameStore.setGameCrashed(false)
    })

    // ===== MATCH SOCKET EVENTS =====

    socket.on('matches', (matches) => {
      console.log(`[Socket] Received matches list | count: ${matches.length}`)
      matchStore.setMatches(matches)
    })

    socket.on('match-created', (data) => {
      console.log(`[Socket] Match created | ID: ${data.matchId}, Stake: ${data.stake}`)
      matchStore.setCreatedMatchId(data.matchId)
    })

    socket.on('match-ready', (data) => {
      console.log(`[Socket] Match ready | ID: ${data.matchId}`)
      matchStore.setMatchReady(data.matchId)
    })

    socket.on('match-change', (match) => {
      console.log(`[Socket] Match change received | ID: ${match.id}`)
      matchStore.setCurrentMatch(match)

      // If we were waiting for match to be ready, navigate now
      if (matchStore.matchReady === match.id && onMatchReadyCallback) {
        console.log(`[Socket] Match ready and state received, navigating to match ${match.id}`)
        onMatchReadyCallback(match.id)
        matchStore.setMatchReady(null)
      }
    })

    socket.on('match-cancelled', (data) => {
      console.log(`[Socket] Match cancelled | ID: ${data.matchId}`)
      matchStore.clearMatch()
    })

    socket.on('match-error', (data) => {
      console.error(`[Socket] Match error: ${data.error}`)
      matchStore.setError(data.error)
    })

    // ===== REDIS DEMO SOCKET EVENTS FOR MATCHES =====
    socket.on('match-crashed', (data) => {
      console.log(`[Socket] [Redis Demo] Match crashed: ${data.matchID}`)
      matchStore.setMatchCrashed(true)
    })

    socket.on('match-recovered', (data) => {
      console.log(`[Socket] [Redis Demo] Match recovered: ${data.matchID}`)
      matchStore.setMatchCrashed(false)
    })
  }

  return {
    socket,
    joined,
    connected,
    setOnGameReady,
    setOnMatchReady,
    connect,
    disconnect,
    emitJoin,
    emitLeave,
    // Game events
    emitGetGames,
    emitCreateGame,
    emitJoinGame,
    emitPlayCard,
    emitGetGame,
    emitResignGame,
    emitCancelGame,
    // Redis demo events
    emitCrashGame,
    emitRecoverGame,
    // Match events
    emitGetMatches,
    emitCreateMatch,
    emitJoinMatch,
    emitMatchPlayCard,
    emitGetMatch,
    emitResignMatch,
    emitCancelMatch,
    // Redis demo events for matches
    emitCrashMatch,
    emitRecoverMatch,
    initialize,
  }
})
