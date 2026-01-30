import { defineStore } from 'pinia'
import { ref, inject } from 'vue'
import axios from 'axios'
import { toast } from 'vue-sonner'
import router from '@/router'
import { useAuthStore } from './auth'

let interceptorsRegistered = false

export const useAPIStore = defineStore('api', () => {
  // Use the same key as provided in `main.js`: app.provide('apiBaseURL', API_BASE_URL)
  const API_BASE_URL = inject('apiBaseURL')

  const token = ref(localStorage.getItem('token'))
  const metadata = ref(null)

  const authStore = useAuthStore()

  if (!interceptorsRegistered) {
    interceptorsRegistered = true
    axios.interceptors.request.use(
      (config) => {
        const localToken = localStorage.getItem('token')
        if (localToken) {
          config.headers.Authorization = `Bearer ${localToken}`
        }
        return config
      },
      (error) => {
        return Promise.reject(error)
      },
    )

    axios.interceptors.response.use(
      (response) => {
        return response
      },
      (error) => {
        if (error.response && error.response.status === 403) {
          localStorage.removeItem('token')
          token.value = null
          authStore.clearUser()

          const message = error.response.data.message || 'Access denied: Your account is blocked.'
          toast.error(message)
          router.push('/login')
        }
        return Promise.reject(error)
      },
    )
  }

  // AUTH
  const postLogin = async (credentials) => {
    const response = await axios.post(`${API_BASE_URL}/auth/login`, credentials)
    token.value = response.data.token
    localStorage.setItem('token', token.value)
    return response
  }

  const postLogout = async () => {
    await axios.post(`${API_BASE_URL}/auth/logout`)
    token.value = undefined
    localStorage.removeItem('token')
  }

  const postRegister = async (formData) => {
    const response = await axios.post(`${API_BASE_URL}/auth/register`, formData, {
      headers: {
        'Content-Type': 'multipart/form-data',
      },
    })
    token.value = response.data.token
    localStorage.setItem('token', token.value)
    return response
  }

  // Users
  const getAuthUser = () => {
    return axios.get(`${API_BASE_URL}/users/me`)
  }

  const updateProfile = async (formData) => {
    return axios.post(`${API_BASE_URL}/users/me`, formData, {
      headers: {
        'Content-Type': 'multipart/form-data',
      },
    })
  }

  const updatePassword = async (data) => {
    return axios.put(`${API_BASE_URL}/users/me/password`, data)
  }

  const deleteAccount = async (data) => {
    return axios.delete(`${API_BASE_URL}/users/me`, { data })
  }

  //Get metadata
  const getMetadata = async () => {
    const response = await axios.get(`${API_BASE_URL}/metadata`)
    metadata.value = response.data
    return response
  }

  // Administration
  const getUsers = (params) => {
    return axios.get(`${API_BASE_URL}/users`, { params })
  }

  const toggleBlock = async (userId) => {
    return axios.patch(`${API_BASE_URL}/users/${userId}/block`)
  }

  const adminDeleteUser = async (userId) => {
    return axios.delete(`${API_BASE_URL}/users/${userId}`)
  }

  const postAdminCreateUser = (formData) => {
    return axios.post(`${API_BASE_URL}/users`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
  }

  // Coins & Transactions
  const getTransactions = async (page = 1) => {
    return axios.get(`${API_BASE_URL}/coins/transactions`, { params: { page } })
  }

  const purchaseCoins = async (data) => {
    return axios.post(`${API_BASE_URL}/coins/purchase`, data)
  }

  // Games
  const createSinglePlayerGame = async (data) => {
    return axios.post(`${API_BASE_URL}/games/single-player`, data)
  }

  const getGame = async (gameId) => {
    return axios.get(`${API_BASE_URL}/games/${gameId}`)
  }

  const playCard = async (gameId, cardId) => {
    return axios.post(`${API_BASE_URL}/games/${gameId}/play`, { card_id: cardId })
  }

  const continueGame = async (gameId) => {
    return axios.post(`${API_BASE_URL}/games/${gameId}/continue`)
  }

  const getGameHistory = async (page = 1) => {
    return axios.get(`${API_BASE_URL}/games/history`, { params: { page } })
  }

  // Multiplayer Games
  const getPendingGames = async (filters = {}) => {
    return axios.get(`${API_BASE_URL}/games/pending`, { params: filters })
  }

  const createMultiplayerGame = async (data) => {
    return axios.post(`${API_BASE_URL}/games/multiplayer`, data)
  }

  const joinGame = async (gameId) => {
    return axios.post(`${API_BASE_URL}/games/${gameId}/join`)
  }

  // Matches
  const getPendingMatches = async (filters = {}) => {
    return axios.get(`${API_BASE_URL}/matches/pending`, { params: filters })
  }

  const createMatch = async (data) => {
    return axios.post(`${API_BASE_URL}/matches`, data)
  }

  const joinMatch = async (matchId) => {
    return axios.post(`${API_BASE_URL}/matches/${matchId}/join`)
  }

  const getMatchHistory = async (page = 1) => {
    return axios.get(`${API_BASE_URL}/matches/history`, { params: { page } })
  }
  const getAdminStatistics = async () => {
    return axios.get(`${API_BASE_URL}/statistics/admin`)
  }

  const getAdminTransactions = async (params = {}) => {
    return axios.get(`${API_BASE_URL}/admin/transactions`, { params })
  }

  // Guest (Anonymous) Games - No authentication required
  const createGuestGame = async (data) => {
    return axios.post(`${API_BASE_URL}/guest/games`, data)
  }

  const getGuestGame = async (gameId) => {
    return axios.get(`${API_BASE_URL}/guest/games/${gameId}`)
  }

  const playGuestCard = async (gameId, cardId) => {
    return axios.post(`${API_BASE_URL}/guest/games/${gameId}/play`, { card_id: cardId })
  }

  const continueGuestGame = async (gameId) => {
    return axios.post(`${API_BASE_URL}/guest/games/${gameId}/continue`)
  }

  // Guest (Anonymous) Matches - First to 4 wins vs AI
  const createGuestMatch = async (data) => {
    return axios.post(`${API_BASE_URL}/guest/matches`, data)
  }

  const getGuestMatch = async (matchId) => {
    return axios.get(`${API_BASE_URL}/guest/matches/${matchId}`)
  }

  const playGuestMatchCard = async (matchId, cardId) => {
    return axios.post(`${API_BASE_URL}/guest/matches/${matchId}/play`, { card_id: cardId })
  }

  const continueGuestMatch = async (matchId) => {
    return axios.post(`${API_BASE_URL}/guest/matches/${matchId}/continue`)
  }

  const startNextGuestMatchGame = async (matchId) => {
    return axios.post(`${API_BASE_URL}/guest/matches/${matchId}/next-game`)
  }

  // Leaderboards
  const getGlobalLeaderboard = async (type = 'games', variant = null) => {
    const params = { type }
    if (variant) params.variant = variant
    return axios.get(`${API_BASE_URL}/leaderboards/global`, { params })
  }

  const getPlayerStats = async () => {
    return axios.get(`${API_BASE_URL}/leaderboards/me`)
  }

  // Authenticated Single-Player Matches (First to 4 wins vs bot)
  const createAuthSinglePlayerMatch = async (data) => {
    return axios.post(`${API_BASE_URL}/matches/single-player`, data)
  }

  const getAuthSinglePlayerMatch = async (matchId) => {
    return axios.get(`${API_BASE_URL}/matches/single-player/${matchId}`)
  }

  const playAuthSinglePlayerMatchCard = async (matchId, cardId) => {
    return axios.post(`${API_BASE_URL}/matches/single-player/${matchId}/play`, { card_id: cardId })
  }

  const continueAuthSinglePlayerMatch = async (matchId) => {
    return axios.post(`${API_BASE_URL}/matches/single-player/${matchId}/continue`)
  }

  const startNextAuthSinglePlayerMatchGame = async (matchId) => {
    return axios.post(`${API_BASE_URL}/matches/single-player/${matchId}/next-game`)
  }

  // Daily Reward
  const getDailyRewardOptions = () => {
    return axios.get(`${API_BASE_URL}/daily-reward/options`)
  }

  const spinDailyReward = () => {
    return axios.post(`${API_BASE_URL}/daily-reward/spin`)
  }

  // Public Statistics (no auth required)
  const getPublicStatistics = () => {
    return axios.get(`${API_BASE_URL}/statistics/public`)
  }

  return {
    getAdminStatistics,
    token,
    metadata,
    postLogin,
    postLogout,
    postRegister,
    getAuthUser,
    updateProfile,
    updatePassword,
    deleteAccount,
    getMetadata,
    getTransactions,
    purchaseCoins,
    createSinglePlayerGame,
    getGame,
    playCard,
    continueGame,
    getGameHistory,
    // Multiplayer
    getPendingGames,
    createMultiplayerGame,
    joinGame,
    // Matches
    getPendingMatches,
    createMatch,
    joinMatch,
    getMatchHistory,
    // Guest Games (anonymous)
    createGuestGame,
    getGuestGame,
    playGuestCard,
    continueGuestGame,
    // Guest Matches (anonymous, first to 4 wins)
    createGuestMatch,
    getGuestMatch,
    playGuestMatchCard,
    continueGuestMatch,
    startNextGuestMatchGame,
    // Authenticated Single-Player Matches (first to 4 wins vs bot)
    createAuthSinglePlayerMatch,
    getAuthSinglePlayerMatch,
    playAuthSinglePlayerMatchCard,
    continueAuthSinglePlayerMatch,
    startNextAuthSinglePlayerMatchGame,
    // Leaderboards
    getGlobalLeaderboard,
    getPlayerStats,
    // Administration
    getUsers,
    toggleBlock,
    adminDeleteUser,
    postAdminCreateUser,
    getAdminTransactions,
    // Daily Reward
    getDailyRewardOptions,
    spinDailyReward,
    // Public Statistics
    getPublicStatistics,
  }
})
