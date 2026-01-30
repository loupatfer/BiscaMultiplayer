<script setup>
import { computed, onMounted, onUnmounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { useAuthStore } from '@/stores/auth'
import { useGameStore } from '@/stores/game'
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
  Zap,
  Database,
  RefreshCw,
} from 'lucide-vue-next'
import { ref } from 'vue'

const props = defineProps({
  class: { type: null, required: false },
})

const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const gameStore = useGameStore()
const socketStore = useSocketStore()

const selectedCardId = ref(null)
const showResult = ref(false)
const showResignConfirm = ref(false)
const cacheStats = ref({ memoryCacheSize: '?', redisGameCount: '?' })

// Get game state from game store (multiplayer)
const gameState = computed(() => gameStore.multiplayerGame)
const loading = computed(() => gameStore.loading)
const error = computed(() => gameStore.error)

const isMyTurn = computed(() => gameState.value?.is_my_turn)
const isGameOver = computed(() => gameState.value?.game_over)
const didWin = computed(() => gameState.value?.i_won)
const isDraw = computed(() => gameState.value?.is_draw)
const isGameCrashed = computed(() => gameStore.gameCrashed)

// Redis Demo functions
const crashServer = () => {
  if (gameState.value) {
    socketStore.emitCrashGame(gameState.value.id)
    // Request cache stats after a small delay to show the difference
    setTimeout(() => {
      socketStore.socket?.emit('get-cache-stats')
    }, 200)
  }
}

const recoverFromCache = () => {
  if (gameState.value?.id) {
    socketStore.emitRecoverGame(gameState.value.id)
  }
}

// Listen for cache stats
if (socketStore.socket) {
  socketStore.socket.on('cache-stats', (stats) => {
    cacheStats.value = stats
  })
}

const handlePlayCard = (card) => {
  if (!gameState.value || !isMyTurn.value) return
  socketStore.emitPlayCard(gameState.value.id, card.id)
}

const resign = () => {
  if (gameState.value) {
    socketStore.emitResignGame(gameState.value.id)
  }
  showResignConfirm.value = false
}

const goToLobby = () => {
  gameStore.clearMultiplayerGame()
  router.push('/lobby')
}

const goHome = () => {
  gameStore.clearMultiplayerGame()
  router.push('/dashboard')
}

// Watch for game over
watch(isGameOver, async (newVal) => {
  if (newVal) {
    // Wait a bit for API to process game, then refresh user data
    setTimeout(async () => {
      await authStore.refreshUser()
      console.log('[MultiplayerGame] Refreshed user coins:', authStore.currentUser?.coins_balance)
    }, 1500)

    setTimeout(() => {
      showResult.value = true
    }, 1000)
  }
})

// Lifecycle
onMounted(() => {
  const gameId = route.params.gameId
  if (gameId) {
    console.log(`[MultiplayerGame] Mounting for game ${gameId}`)

    // Join the socket room for this game (ensures we receive updates)
    const socket = socketStore.socket
    if (socket?.connected) {
      socket.emit('join-room', `game-${gameId}`)
    }

    // If we don't have game state yet, or it's a different game, request it
    const existingGame = gameStore.multiplayerGame
    if (!existingGame || existingGame.id !== parseInt(gameId)) {
      console.log(`[MultiplayerGame] Requesting game state for ${gameId}`)
      socketStore.emitGetGame(parseInt(gameId))
    } else {
      console.log(`[MultiplayerGame] Using existing game state for ${gameId}`)
    }
  }
})

onUnmounted(() => {
  // Leave the socket room when unmounting
  const gameId = route.params.gameId
  const socket = socketStore.socket
  if (socket?.connected && gameId) {
    socket.emit('leave-room', `game-${gameId}`)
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
            Bisca {{ gameState?.type === '9' ? 'de 9' : 'de 3' }}
          </span>
          <div class="flex items-center gap-2 text-sm text-muted-foreground">
            <Users class="h-4 w-4" />
            vs {{ gameState?.opponent?.nickname || gameState?.opponent?.name || 'Opponent' }}
          </div>
        </div>

        <div class="flex items-center gap-4 text-sm">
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
            :disabled="isGameCrashed"
          >
            <Zap class="h-4 w-4" />
            <span class="hidden sm:inline">Kill Server</span>
          </Button>

          <!-- Coins -->
          <div class="flex items-center gap-1.5 bg-muted px-3 py-1 rounded-full">
            <Coins class="h-4 w-4 text-yellow-500" />
            <span class="font-medium">{{ authStore.currentUser?.coins_balance ?? 0 }}</span>
          </div>
        </div>
      </div>
    </header>

    <!-- Game Content -->
    <main class="flex-1 container px-4 py-4">
      <!-- Loading -->
      <div v-if="!gameState && loading" class="flex items-center justify-center h-full">
        <div
          class="animate-spin w-8 h-8 border-2 border-primary border-t-transparent rounded-full"
        ></div>
      </div>

      <!-- No Game State -->
      <div v-else-if="!gameState" class="flex flex-col items-center justify-center h-full gap-4">
        <p class="text-muted-foreground">Game not found or has ended.</p>
        <Button @click="goToLobby">Back to Lobby</Button>
      </div>

      <!-- Error -->
      <div v-else-if="error" class="flex flex-col items-center justify-center h-full gap-4">
        <p class="text-destructive">{{ error }}</p>
        <Button @click="goToLobby">Back to Lobby</Button>
      </div>

      <!-- Game Board -->
      <div v-else-if="gameState" class="h-full">
        <GameBoard
          :game-state="gameState"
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
              <CardTitle>Resign Game?</CardTitle>
            </CardHeader>
            <CardContent class="space-y-4">
              <p class="text-center text-muted-foreground text-sm">
                If you resign, you will lose this game and forfeit your entry fee.
              </p>
              <div class="flex gap-3">
                <Button variant="outline" class="flex-1" @click="showResignConfirm = false">
                  Cancel
                </Button>
                <Button variant="destructive" class="flex-1" @click="resign"> Resign </Button>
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
          v-if="isGameCrashed"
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
                <p class="text-muted-foreground text-sm"> Memory data was lost...</p>
              </div>

              <div class="bg-green-500/10 border border-green-500/30 rounded-lg p-4">
                <div class="flex items-center gap-3 mb-3">
                  <Database class="w-6 h-6 text-green-500" />
                  <span class="font-semibold text-green-500"> Redis Cache Intact!</span>
                </div>
                <p class="text-sm text-muted-foreground">
                  The game state was persisted in Redis. Click below to recover the game and
                  continue from where you left off.
                </p>
              </div>

              <Button
                class="w-full gap-2 bg-green-600 hover:bg-green-700 text-white h-12 text-lg"
                @click="recoverFromCache"
              >
                <RefreshCw class="w-5 h-5" />
                Recover from Redis
              </Button>

              <p class="text-xs text-center text-muted-foreground">
                This demo simulates a WebSocket server failure. The Redis cache maintains the game state
                for recovery.
              </p>
            </CardContent>
          </Card>
        </div>
      </Transition>
    </Teleport>

    <!-- Game Over Modal -->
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
          v-if="showResult"
          class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4"
        >
          <Card class="w-full max-w-sm border-none shadow-2xl animate-in zoom-in-95 duration-300">
            <CardHeader class="text-center pb-2">
              <div
                class="w-20 h-20 mx-auto rounded-full flex items-center justify-center mb-4"
                :class="didWin ? 'bg-green-500/20' : isDraw ? 'bg-yellow-500/20' : 'bg-red-500/20'"
              >
                <Trophy v-if="didWin" class="w-10 h-10 text-green-500" />
                <Coins v-else-if="isDraw" class="w-10 h-10 text-yellow-500" />
                <Frown v-else class="w-10 h-10 text-red-500" />
              </div>
              <CardTitle class="text-2xl">
                {{ didWin ? 'You Win!' : isDraw ? 'Draw!' : 'You Lose!' }}
              </CardTitle>
            </CardHeader>
            <CardContent class="space-y-4">
              <div class="grid grid-cols-2 gap-4 text-center">
                <div class="bg-muted rounded-lg p-3">
                  <p class="text-2xl font-bold">{{ gameState?.my_points || 0 }}</p>
                  <p class="text-xs text-muted-foreground">Your Points</p>
                </div>
                <div class="bg-muted rounded-lg p-3">
                  <p class="text-2xl font-bold">{{ gameState?.opponent_points || 0 }}</p>
                  <p class="text-xs text-muted-foreground">Opponent Points</p>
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
