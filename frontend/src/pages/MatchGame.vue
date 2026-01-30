<script setup>
import { computed, onMounted, onUnmounted, watch, ref } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { useAuthStore } from '@/stores/auth'
import { useMatchStore } from '@/stores/match'
import { useSocketStore } from '@/stores/socket'
import GameBoard from '@/components/game/GameBoard.vue'
import {
  ArrowLeft,
  Trophy,
  Frown,
  Coins,
  RotateCcw,
  Home,
  Clock,
  Flag,
  Users,
  Target,
  Zap,
  Database,
  RefreshCw,
} from 'lucide-vue-next'

const props = defineProps({
  class: { type: null, required: false },
})

const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const matchStore = useMatchStore()
const socketStore = useSocketStore()

const selectedCardId = ref(null)
const showMatchResult = ref(false)
const showGameResult = ref(false)
const showResignConfirm = ref(false)
const lastGameResult = ref(null)
const matchCacheStats = ref({ memoryCacheSize: '?', redisMatchCount: '?' })

// Get match state from match store
const matchState = computed(() => matchStore.currentMatch)
const loading = computed(() => matchStore.loading)
const error = computed(() => matchStore.error)

// Current game within the match
const currentGame = computed(() => matchState.value?.currentGame)
const isMyTurn = computed(() => currentGame.value?.is_my_turn)
const isGameOver = computed(() => currentGame.value?.game_over)
const isMatchOver = computed(() => matchState.value?.match_over)
const didWinMatch = computed(() => matchState.value?.i_won_match)
const didWinGame = computed(() => currentGame.value?.i_won_game)
const isGameDraw = computed(() => currentGame.value?.is_draw)
const isMatchCrashed = computed(() => matchStore.matchCrashed)

// Redis Demo functions
const crashServer = () => {
  if (matchState.value) {
    socketStore.emitCrashMatch(matchState.value.id)
    setTimeout(() => {
      socketStore.socket?.emit('get-match-cache-stats')
    }, 200)
  }
}

const recoverFromCache = () => {
  if (matchState.value?.id) {
    socketStore.emitRecoverMatch(matchState.value.id)
  }
}

// Listen for match cache stats
if (socketStore.socket) {
  socketStore.socket.on('match-cache-stats', (stats) => {
    matchCacheStats.value = stats
  })
}

// Format game state for GameBoard component (same structure as multiplayer game)
const gameBoardState = computed(() => {
  if (!currentGame.value || !matchState.value) return null

  return {
    id: matchState.value.id,
    type: matchState.value.type,
    status: currentGame.value.status,
    my_hand: currentGame.value.my_hand,
    opponent_card_count: currentGame.value.opponent_card_count,
    stock_count: currentGame.value.stock_count,
    trump_card: currentGame.value.trump_card,
    trump_suit: currentGame.value.trump_suit,
    current_turn: currentGame.value.current_turn,
    is_my_turn: currentGame.value.is_my_turn,
    current_trick: currentGame.value.current_trick,
    my_tricks_count: currentGame.value.my_tricks_count,
    opponent_tricks_count: currentGame.value.opponent_tricks_count,
    my_points: currentGame.value.my_points,
    opponent_points: currentGame.value.opponent_points,
    must_follow_suit: currentGame.value.must_follow_suit,
    last_completed_trick: currentGame.value.last_completed_trick,
    last_trick_winner: currentGame.value.last_trick_winner,
    game_over: currentGame.value.game_over,
    winner: currentGame.value.winner,
    i_won: currentGame.value.i_won_game,
    is_draw: currentGame.value.is_draw,
  }
})

const handlePlayCard = (card) => {
  if (!matchState.value || !isMyTurn.value) return
  socketStore.emitMatchPlayCard(matchState.value.id, card.id)
}

const resign = () => {
  if (matchState.value) {
    socketStore.emitResignMatch(matchState.value.id)
  }
  showResignConfirm.value = false
}

const goToLobby = () => {
  matchStore.clearMatch()
  router.push('/lobby')
}

const goHome = () => {
  matchStore.clearMatch()
  router.push('/dashboard')
}

const continueToNextGame = () => {
  showGameResult.value = false
  lastGameResult.value = null
}

// Watch for game over within match
watch(isGameOver, async (newVal, oldVal) => {
  if (newVal && !oldVal && !isMatchOver.value) {
    // Game ended but match continues
    lastGameResult.value = {
      won: didWinGame.value,
      draw: isGameDraw.value,
      myPoints: currentGame.value?.my_points,
      opponentPoints: currentGame.value?.opponent_points,
    }

    setTimeout(() => {
      showGameResult.value = true
    }, 1000)
  }
})

// Watch for match over
watch(isMatchOver, async (newVal) => {
  if (newVal) {
    showGameResult.value = false

    // Refresh user coins
    setTimeout(async () => {
      await authStore.refreshUser()
      console.log('[MatchGame] Refreshed user coins:', authStore.currentUser?.coins_balance)
    }, 1500)

    setTimeout(() => {
      showMatchResult.value = true
    }, 1000)
  }
})

// Lifecycle
onMounted(() => {
  const matchId = route.params.matchId
  if (matchId) {
    console.log(`[MatchGame] Mounting for match ${matchId}`)

    // Join the socket room for this match
    const socket = socketStore.socket
    if (socket?.connected) {
      socket.emit('join-room', `match-${matchId}`)
    }

    // If we don't have match state yet, request it
    const existingMatch = matchStore.currentMatch
    if (!existingMatch || existingMatch.id !== parseInt(matchId)) {
      console.log(`[MatchGame] Requesting match state for ${matchId}`)
      socketStore.emitGetMatch(parseInt(matchId))
    }
  }
})

onUnmounted(() => {
  const matchId = route.params.matchId
  const socket = socketStore.socket
  if (socket?.connected && matchId) {
    socket.emit('leave-room', `match-${matchId}`)
  }
})
</script>

<template>
  <div :class="cn('min-h-screen flex flex-col bg-background', props.class)">
    <!-- Header -->
    <header class="border-b bg-background/95 backdrop-blur sticky top-0 z-50">
      <div class="container flex h-14 items-center justify-between px-4">
        <div class="flex items-center gap-4">
          <Button variant="ghost" size="icon" @click="showResignConfirm = true">
            <ArrowLeft class="h-5 w-5" />
          </Button>
          <span class="font-bold text-lg">
            Match - Bisca {{ matchState?.type === '9' ? 'de 9' : 'de 3' }}
          </span>
          <div class="flex items-center gap-2 text-sm text-muted-foreground">
            <Users class="h-4 w-4" />
            vs {{ matchState?.opponent?.nickname || matchState?.opponent?.name || 'Opponent' }}
          </div>
        </div>

        <div class="flex items-center gap-4 text-sm">
          <!-- Match Score (Marks) -->
          <div class="flex items-center gap-2 px-3 py-1 bg-primary/10 rounded-full">
            <Target class="h-4 w-4 text-primary" />
            <span class="font-bold text-primary">
              {{ matchState?.my_marks || 0 }} - {{ matchState?.opponent_marks || 0 }}
            </span>
            <span class="text-xs text-muted-foreground">(First to 4)</span>
          </div>

          <!-- Game Number -->
          <div class="text-muted-foreground">Game {{ matchState?.currentGameNumber || 1 }}</div>

          <!-- Turn Indicator -->
          <div
            class="flex items-center gap-1.5 px-3 py-1 rounded-full"
            :class="isMyTurn ? 'bg-green-500/20 text-green-500' : 'bg-muted text-muted-foreground'"
          >
            <Clock class="h-4 w-4" />
            <span class="font-medium">{{ isMyTurn ? 'Your turn' : 'Opponent turn' }}</span>
          </div>

          <!-- Resign Button -->
          <Button variant="outline" size="sm" class="gap-1" @click="showResignConfirm = true">
            <Flag class="h-4 w-4" />
            <span class="hidden sm:inline">Resign</span>
          </Button>

          <!-- Redis Demo: Crash Server Button -->
          <Button
            variant="destructive"
            size="sm"
            class="gap-1 bg-red-600 hover:bg-red-700"
            @click="crashServer"
            :disabled="isMatchCrashed"
          >
            <Zap class="h-4 w-4" />
            <span class="hidden sm:inline">Kill Server</span>
          </Button>

          <!-- Stake Info -->
          <div class="flex items-center gap-1.5 bg-amber-500/10 px-3 py-1 rounded-full">
            <Coins class="h-4 w-4 text-amber-500" />
            <span class="font-medium text-amber-600">{{ matchState?.stake || 0 }}</span>
          </div>
        </div>
      </div>
    </header>

    <!-- Game Content -->
    <main class="flex-1 container px-4 py-4">
      <!-- Loading -->
      <div v-if="!matchState && loading" class="flex items-center justify-center h-full">
        <div
          class="animate-spin w-8 h-8 border-2 border-primary border-t-transparent rounded-full"
        ></div>
      </div>

      <!-- No Match State -->
      <div v-else-if="!matchState" class="flex flex-col items-center justify-center h-full gap-4">
        <p class="text-muted-foreground">Match not found or has ended.</p>
        <Button @click="goToLobby">Back to Lobby</Button>
      </div>

      <!-- Error -->
      <div v-else-if="error" class="flex flex-col items-center justify-center h-full gap-4">
        <p class="text-destructive">{{ error }}</p>
        <Button @click="goToLobby">Back to Lobby</Button>
      </div>

      <!-- Game Board -->
      <div v-else-if="gameBoardState" class="h-full">
        <GameBoard
          :game-state="gameBoardState"
          :loading="loading"
          v-model:selected-card-id="selectedCardId"
          @play-card="handlePlayCard"
        />
      </div>
    </main>

    <!-- Resign Confirmation Modal -->
    <Teleport to="body">
      <Transition
        enter-active-class="transition duration-200"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition duration-150"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
      >
        <div
          v-if="showResignConfirm"
          class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4"
          @click.self="showResignConfirm = false"
        >
          <Card class="w-full max-w-sm border-none shadow-2xl">
            <CardHeader class="text-center pb-2">
              <div
                class="w-16 h-16 mx-auto rounded-full bg-red-500/20 flex items-center justify-center mb-2"
              >
                <Flag class="w-8 h-8 text-red-500" />
              </div>
              <CardTitle>Resign Match?</CardTitle>
            </CardHeader>
            <CardContent class="space-y-4">
              <p class="text-center text-muted-foreground text-sm">
                If you resign, you will <strong>forfeit the entire match</strong> and lose your
                stake of {{ matchState?.stake }} coins.
              </p>
              <div class="flex gap-3">
                <Button variant="outline" class="flex-1" @click="showResignConfirm = false">
                  Cancel
                </Button>
                <Button variant="destructive" class="flex-1" @click="resign"> Resign Match </Button>
              </div>
            </CardContent>
          </Card>
        </div>
      </Transition>
    </Teleport>

    <!-- Redis Demo: Server Crashed Overlay -->
    <Teleport to="body">
      <Transition
        enter-active-class="transition duration-300"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition duration-200"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
      >
        <div
          v-if="isMatchCrashed"
          class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 backdrop-blur-md p-4"
        >
          <Card class="w-full max-w-lg border-red-500/50 border-2 shadow-2xl bg-background/95">
            <CardHeader class="text-center pb-4">
              <div
                class="w-20 h-20 mx-auto rounded-full bg-red-500/20 flex items-center justify-center mb-4 animate-pulse"
              >
                <Zap class="w-10 h-10 text-red-500" />
              </div>
              <CardTitle class="text-2xl text-red-500">Server Crashed!</CardTitle>
            </CardHeader>
            <CardContent class="space-y-6">
              <div class="bg-red-500/10 border border-red-500/30 rounded-lg p-4 text-center">
                <p class="text-red-400 font-mono text-sm mb-2">[ERROR] WebSocket connection lost</p>
                <p class="text-muted-foreground text-sm">Memory data was lost...</p>
              </div>

              <div class="bg-green-500/10 border border-green-500/30 rounded-lg p-4">
                <div class="flex items-center gap-3 mb-3">
                  <Database class="w-6 h-6 text-green-500" />
                  <span class="font-semibold text-green-500">Redis Cache Intact!</span>
                </div>
                <p class="text-sm text-muted-foreground">
                  The match state was persisted in Redis. Click below to recover.
                </p>
              </div>

              <Button
                class="w-full gap-2 bg-green-600 hover:bg-green-700 text-white h-12 text-lg"
                @click="recoverFromCache"
              >
                <RefreshCw class="w-5 h-5" />
                Recover Match from Redis
              </Button>

              <p class="text-xs text-center text-muted-foreground">
                This simulates a WebSocket server crash.
              </p>
            </CardContent>
          </Card>
        </div>
      </Transition>
    </Teleport>

    <!-- Game Over Modal (within match - game ended but match continues) -->
    <Teleport to="body">
      <Transition
        enter-active-class="transition duration-300"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition duration-200"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
      >
        <div
          v-if="showGameResult && lastGameResult"
          class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4"
        >
          <Card class="w-full max-w-sm border-none shadow-2xl animate-in zoom-in-95 duration-300">
            <CardHeader class="text-center pb-2">
              <div
                class="w-16 h-16 mx-auto rounded-full flex items-center justify-center mb-4"
                :class="
                  lastGameResult.won
                    ? 'bg-green-500/20'
                    : lastGameResult.draw
                      ? 'bg-yellow-500/20'
                      : 'bg-red-500/20'
                "
              >
                <Trophy v-if="lastGameResult.won" class="w-8 h-8 text-green-500" />
                <Coins v-else-if="lastGameResult.draw" class="w-8 h-8 text-yellow-500" />
                <Frown v-else class="w-8 h-8 text-red-500" />
              </div>
              <CardTitle class="text-xl">
                Game {{ matchState?.currentGameNumber - 1 }} -
                {{ lastGameResult.won ? 'You Won!' : lastGameResult.draw ? 'Draw!' : 'You Lost!' }}
              </CardTitle>
            </CardHeader>
            <CardContent class="space-y-4">
              <!-- Game Points -->
              <div class="grid grid-cols-2 gap-4 text-center">
                <div class="bg-muted rounded-lg p-3">
                  <p class="text-xl font-bold">{{ lastGameResult.myPoints || 0 }}</p>
                  <p class="text-xs text-muted-foreground">Your Points</p>
                </div>
                <div class="bg-muted rounded-lg p-3">
                  <p class="text-xl font-bold">{{ lastGameResult.opponentPoints || 0 }}</p>
                  <p class="text-xs text-muted-foreground">Opponent Points</p>
                </div>
              </div>

              <!-- Match Score -->
              <div class="bg-primary/10 rounded-lg p-4 text-center">
                <p class="text-sm text-muted-foreground mb-1">Match Score</p>
                <p class="text-3xl font-bold text-primary">
                  {{ matchState?.my_marks || 0 }} - {{ matchState?.opponent_marks || 0 }}
                </p>
                <p class="text-xs text-muted-foreground mt-1">First to 4 marks wins</p>
              </div>

              <Button class="w-full" @click="continueToNextGame">
                Continue to Game {{ matchState?.currentGameNumber }}
              </Button>
            </CardContent>
          </Card>
        </div>
      </Transition>
    </Teleport>

    <!-- Match Over Modal -->
    <Teleport to="body">
      <Transition
        enter-active-class="transition duration-300"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition duration-200"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
      >
        <div
          v-if="showMatchResult"
          class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4"
        >
          <Card class="w-full max-w-sm border-none shadow-2xl animate-in zoom-in-95 duration-300">
            <CardHeader class="text-center pb-2">
              <div
                class="w-20 h-20 mx-auto rounded-full flex items-center justify-center mb-4"
                :class="didWinMatch ? 'bg-green-500/20' : 'bg-red-500/20'"
              >
                <Trophy v-if="didWinMatch" class="w-10 h-10 text-green-500" />
                <Frown v-else class="w-10 h-10 text-red-500" />
              </div>
              <CardTitle class="text-2xl">
                {{ didWinMatch ? 'Match Won!' : 'Match Lost!' }}
              </CardTitle>
            </CardHeader>
            <CardContent class="space-y-4">
              <!-- Final Match Score -->
              <div class="bg-primary/10 rounded-lg p-4 text-center">
                <p class="text-sm text-muted-foreground mb-1">Final Score</p>
                <p class="text-4xl font-bold text-primary">
                  {{ matchState?.my_marks || 0 }} - {{ matchState?.opponent_marks || 0 }}
                </p>
              </div>

              <!-- Winnings/Losses -->
              <div class="bg-muted rounded-lg p-4 text-center">
                <p class="text-sm text-muted-foreground mb-1">
                  {{ didWinMatch ? 'You Won' : 'You Lost' }}
                </p>
                <div class="flex items-center justify-center gap-2">
                  <Coins class="h-6 w-6 text-yellow-500" />
                  <span
                    class="text-2xl font-bold"
                    :class="didWinMatch ? 'text-green-500' : 'text-red-500'"
                  >
                    {{ didWinMatch ? '+' : '-'
                    }}{{ didWinMatch ? matchState?.winner_payout : matchState?.stake }} coins
                  </span>
                </div>
              </div>

              <!-- Total Points -->
              <div class="grid grid-cols-2 gap-4 text-center">
                <div class="bg-muted rounded-lg p-3">
                  <p class="text-xl font-bold">{{ matchState?.my_total_points || 0 }}</p>
                  <p class="text-xs text-muted-foreground">Your Total Points</p>
                </div>
                <div class="bg-muted rounded-lg p-3">
                  <p class="text-xl font-bold">{{ matchState?.opponent_total_points || 0 }}</p>
                  <p class="text-xs text-muted-foreground">Opponent Total</p>
                </div>
              </div>

              <div class="flex gap-3">
                <Button variant="outline" class="flex-1 gap-2" @click="goHome">
                  <Home class="w-4 h-4" />
                  Home
                </Button>
                <Button class="flex-1 gap-2" @click="goToLobby">
                  <RotateCcw class="w-4 h-4" />
                  Play Again
                </Button>
              </div>
            </CardContent>
          </Card>
        </div>
      </Transition>
    </Teleport>
  </div>
</template>
