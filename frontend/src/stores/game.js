import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { useAPIStore } from './api'
import { useAuthStore } from './auth'

export const useGameStore = defineStore('game', () => {
  const apiStore = useAPIStore()
  const authStore = useAuthStore()

  // Single player state
  const currentGame = ref(null)
  const loading = ref(false)
  const error = ref(null)

  // Multiplayer state (following professor's pattern)
  const games = ref([])
  const multiplayerGame = ref(null)
  const createdGameId = ref(null)
  const gameReady = ref(null) // Stores game ID when ready
  const gameCrashed = ref(false) // Redis demo: tracks if game was "crashed"

  // Single player methods
  const createSinglePlayerGame = async (type = '3') => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.createSinglePlayerGame({ type })
      currentGame.value = response.data.game
      return currentGame.value
    } catch (err) {
      error.value = err.response?.data?.message || 'Failed to create game'
      throw err
    } finally {
      loading.value = false
    }
  }

  const getGame = async (gameId) => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.getGame(gameId)
      currentGame.value = response.data.game
      return currentGame.value
    } catch (err) {
      error.value = err.response?.data?.message || 'Failed to get game'
      throw err
    } finally {
      loading.value = false
    }
  }

  const playCard = async (gameId, cardId) => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.playCard(gameId, cardId)
      currentGame.value = response.data.game
      return currentGame.value
    } catch (err) {
      error.value =
        err.response?.data?.error || err.response?.data?.message || 'Failed to play card'
      throw err
    } finally {
      loading.value = false
    }
  }

  const clearGame = () => {
    currentGame.value = null
    error.value = null
  }

  const continueGame = async (gameId) => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.continueGame(gameId)
      currentGame.value = response.data.game
      return currentGame.value
    } catch (err) {
      error.value = err.response?.data?.error || err.response?.data?.message || 'Failed to continue'
      throw err
    } finally {
      loading.value = false
    }
  }

  // Multiplayer methods 
  const setGames = (newGames) => {
    games.value = newGames
    console.log(`[Game] Games changed | game count ${games.value.length}`)
  }

  const setMultiplayerGame = (game) => {
    multiplayerGame.value = game
    console.log(`[Game] Multiplayer game changed`)
  }

  const setCreatedGameId = (id) => {
    createdGameId.value = id
  }

  const setGameReady = (gameId) => {
    gameReady.value = gameId // Store the actual game ID
  }

  const setGameError = (err) => {
    error.value = err
  }

  const setGameCrashed = (crashed) => {
    gameCrashed.value = crashed
  }

  const clearMultiplayerGame = () => {
    multiplayerGame.value = null
    createdGameId.value = null
    gameReady.value = null
    gameCrashed.value = false
  }

  // Guest (anonymous) game methods
  const guestGame = ref(null)
  const guestId = ref(localStorage.getItem('guestId') || null)

  const createGuestGame = async (type = '3') => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.createGuestGame({
        type,
        guest_id: guestId.value,
      })
      guestGame.value = response.data.game
      // Store guest ID for future games
      if (response.data.guest_id && !guestId.value) {
        guestId.value = response.data.guest_id
        localStorage.setItem('guestId', guestId.value)
      }
      return guestGame.value
    } catch (err) {
      error.value =
        err.response?.data?.error || err.response?.data?.message || 'Failed to create game'
      throw err
    } finally {
      loading.value = false
    }
  }

  const getGuestGame = async (gameId) => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.getGuestGame(gameId)
      guestGame.value = response.data.game
      return guestGame.value
    } catch (err) {
      error.value = err.response?.data?.error || err.response?.data?.message || 'Failed to get game'
      throw err
    } finally {
      loading.value = false
    }
  }

  const playGuestCard = async (gameId, cardId) => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.playGuestCard(gameId, cardId)
      guestGame.value = response.data.game
      return guestGame.value
    } catch (err) {
      error.value =
        err.response?.data?.error || err.response?.data?.message || 'Failed to play card'
      throw err
    } finally {
      loading.value = false
    }
  }

  const continueGuestGame = async (gameId) => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.continueGuestGame(gameId)
      guestGame.value = response.data.game
      return guestGame.value
    } catch (err) {
      error.value = err.response?.data?.error || err.response?.data?.message || 'Failed to continue'
      throw err
    } finally {
      loading.value = false
    }
  }

  const clearGuestGame = () => {
    guestGame.value = null
    error.value = null
  }

  // Guest (anonymous) match methods - First to 4 wins vs AI
  const guestMatch = ref(null)

  const createGuestMatch = async (type = '3') => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.createGuestMatch({
        type,
        guest_id: guestId.value,
      })
      guestMatch.value = response.data.match
      // Store guest ID for future games
      if (response.data.guest_id && !guestId.value) {
        guestId.value = response.data.guest_id
        localStorage.setItem('guestId', guestId.value)
      }
      return guestMatch.value
    } catch (err) {
      error.value =
        err.response?.data?.error || err.response?.data?.message || 'Failed to create match'
      throw err
    } finally {
      loading.value = false
    }
  }

  const getGuestMatch = async (matchId) => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.getGuestMatch(matchId)
      guestMatch.value = response.data.match
      return guestMatch.value
    } catch (err) {
      error.value =
        err.response?.data?.error || err.response?.data?.message || 'Failed to get match'
      throw err
    } finally {
      loading.value = false
    }
  }

  const playGuestMatchCard = async (matchId, cardId) => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.playGuestMatchCard(matchId, cardId)
      guestMatch.value = response.data.match
      return guestMatch.value
    } catch (err) {
      error.value =
        err.response?.data?.error || err.response?.data?.message || 'Failed to play card'
      throw err
    } finally {
      loading.value = false
    }
  }

  const continueGuestMatch = async (matchId) => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.continueGuestMatch(matchId)
      guestMatch.value = response.data.match
      return guestMatch.value
    } catch (err) {
      error.value = err.response?.data?.error || err.response?.data?.message || 'Failed to continue'
      throw err
    } finally {
      loading.value = false
    }
  }

  const startNextGuestMatchGame = async (matchId) => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.startNextGuestMatchGame(matchId)
      guestMatch.value = response.data.match
      return guestMatch.value
    } catch (err) {
      error.value =
        err.response?.data?.error || err.response?.data?.message || 'Failed to start next game'
      throw err
    } finally {
      loading.value = false
    }
  }

  const clearGuestMatch = () => {
    guestMatch.value = null
    error.value = null
  }

  // Authenticated single-player match methods - First to 4 wins vs AI
  const authMatch = ref(null)

  const createAuthSinglePlayerMatch = async (type = '3') => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.createAuthSinglePlayerMatch({ type })
      authMatch.value = response.data.match
      return authMatch.value
    } catch (err) {
      error.value =
        err.response?.data?.error || err.response?.data?.message || 'Failed to create match'
      throw err
    } finally {
      loading.value = false
    }
  }

  const getAuthSinglePlayerMatch = async (matchId) => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.getAuthSinglePlayerMatch(matchId)
      authMatch.value = response.data.match
      return authMatch.value
    } catch (err) {
      error.value =
        err.response?.data?.error || err.response?.data?.message || 'Failed to get match'
      throw err
    } finally {
      loading.value = false
    }
  }

  const playAuthMatchCard = async (matchId, cardId) => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.playAuthSinglePlayerMatchCard(matchId, cardId)
      authMatch.value = response.data.match
      return authMatch.value
    } catch (err) {
      error.value =
        err.response?.data?.error || err.response?.data?.message || 'Failed to play card'
      throw err
    } finally {
      loading.value = false
    }
  }

  const continueAuthMatch = async (matchId) => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.continueAuthSinglePlayerMatch(matchId)
      authMatch.value = response.data.match
      return authMatch.value
    } catch (err) {
      error.value = err.response?.data?.error || err.response?.data?.message || 'Failed to continue'
      throw err
    } finally {
      loading.value = false
    }
  }

  const startNextAuthMatchGame = async (matchId) => {
    loading.value = true
    error.value = null
    try {
      const response = await apiStore.startNextAuthSinglePlayerMatchGame(matchId)
      authMatch.value = response.data.match
      return authMatch.value
    } catch (err) {
      error.value =
        err.response?.data?.error || err.response?.data?.message || 'Failed to start next game'
      throw err
    } finally {
      loading.value = false
    }
  }

  const clearAuthMatch = () => {
    authMatch.value = null
    error.value = null
  }

  const myGames = computed(() => {
    return games.value.filter((game) => game.creator == authStore.currentUser?.id)
  })

  const availableGames = computed(() => {
    return games.value.filter((game) => game.creator != authStore.currentUser?.id)
  })

  return {
    // Single player
    currentGame,
    loading,
    error,
    createSinglePlayerGame,
    getGame,
    playCard,
    continueGame,
    clearGame,
    // Multiplayer
    games,
    multiplayerGame,
    createdGameId,
    gameReady,
    gameCrashed,
    myGames,
    availableGames,
    setGames,
    setMultiplayerGame,
    setCreatedGameId,
    setGameReady,
    setGameError,
    setGameCrashed,
    clearMultiplayerGame,
    // Guest games (anonymous)
    guestGame,
    guestId,
    createGuestGame,
    getGuestGame,
    playGuestCard,
    continueGuestGame,
    clearGuestGame,
    // Guest matches (anonymous, first to 4 wins)
    guestMatch,
    createGuestMatch,
    getGuestMatch,
    playGuestMatchCard,
    continueGuestMatch,
    startNextGuestMatchGame,
    clearGuestMatch,
    // Authenticated single-player matches (first to 4 wins vs bot)
    authMatch,
    createAuthSinglePlayerMatch,
    getAuthSinglePlayerMatch,
    playAuthMatchCard,
    continueAuthMatch,
    startNextAuthMatchGame,
    clearAuthMatch,
  }
})
