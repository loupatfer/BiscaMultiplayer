import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { useAuthStore } from './auth'

export const useMatchStore = defineStore('match', () => {
  const authStore = useAuthStore()

  // Match state
  const matches = ref([])
  const currentMatch = ref(null)
  const createdMatchId = ref(null)
  const matchReady = ref(null)
  const matchCrashed = ref(false) // Redis demo: tracks if match was "crashed"
  const loading = ref(false)
  const error = ref(null)

  // Constants
  const MIN_STAKE = 3
  const MAX_STAKE = 100
  const MARKS_TO_WIN = 4

  // Computed: matches I created
  const myMatches = computed(() => {
    return matches.value.filter((match) => match.creator === authStore.currentUser?.id)
  })

  // Computed: matches I can join
  const availableMatches = computed(() => {
    return matches.value.filter((match) => match.creator !== authStore.currentUser?.id)
  })

  // Set matches list (from WebSocket)
  const setMatches = (newMatches) => {
    matches.value = newMatches
    console.log(`[Match] Matches changed | count: ${matches.value.length}`)
  }

  // Set current match state (from WebSocket)
  const setCurrentMatch = (match) => {
    currentMatch.value = match
    console.log(`[Match] Current match changed`, match?.id)
  }

  // Set created match ID
  const setCreatedMatchId = (id) => {
    createdMatchId.value = id
  }

  // Set match ready (when opponent joins)
  const setMatchReady = (matchId) => {
    matchReady.value = matchId
  }

  // Set error
  const setError = (err) => {
    error.value = err
  }

  // Clear current match
  const clearMatch = () => {
    currentMatch.value = null
    createdMatchId.value = null
    matchReady.value = null
    matchCrashed.value = false
    error.value = null
  }

  // Set match crashed (Redis demo)
  const setMatchCrashed = (crashed) => {
    matchCrashed.value = crashed
  }

  // Helper: check if user can afford stake
  const canAffordStake = (stake) => {
    return (authStore.currentUser?.coins_balance || 0) >= stake
  }

  // Helper: calculate potential winnings
  const calculateWinnings = (stake) => {
    return stake * 2 - 1 // Both players stake minus 1 coin commission
  }

  return {
    // State
    matches,
    currentMatch,
    createdMatchId,
    matchReady,
    matchCrashed,
    loading,
    error,

    // Constants
    MIN_STAKE,
    MAX_STAKE,
    MARKS_TO_WIN,

    // Computed
    myMatches,
    availableMatches,

    // Methods
    setMatches,
    setCurrentMatch,
    setCreatedMatchId,
    setMatchReady,
    setError,
    setMatchCrashed,
    clearMatch,
    canAffordStake,
    calculateWinnings,
  }
})
