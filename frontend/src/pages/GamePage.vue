<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { useAuthStore } from '@/stores/auth'
import { useGameStore } from '@/stores/game'
import GameBoard from '@/components/game/GameBoard.vue'
import { ArrowLeft, Trophy, Frown, Coins, RotateCcw, Home } from 'lucide-vue-next'

const props = defineProps({
  class: { type: null, required: false },
})

const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const gameStore = useGameStore()

const selectedCardId = ref(null)
const showResult = ref(false)

const gameState = computed(() => gameStore.currentGame)
const loading = computed(() => gameStore.loading)
const error = computed(() => gameStore.error)

const isGameOver = computed(() => gameState.value?.game_over)
const didWin = computed(() => {
  if (!gameState.value) return false
  return gameState.value.winner === authStore.currentUser?.id
})

const handlePlayCard = async (card) => {
  if (!gameState.value || loading.value) return

  try {
    await gameStore.playCard(gameState.value.id, card.id)
  } catch (err) {
    console.error('Failed to play card:', err)
  }
}

const startNewGame = async () => {
  showResult.value = false
  selectedCardId.value = null
  try {
    await gameStore.createSinglePlayerGame(gameState.value?.type || '3')
    router.push(`/game/${gameStore.currentGame.id}`)
  } catch (err) {
    console.error('Failed to start new game:', err)
  }
}

const goHome = () => {
  gameStore.clearGame()
  router.push('/dashboard')
}

// Watch for game over
watch(isGameOver, (newVal) => {
  if (newVal) {
    setTimeout(() => {
      showResult.value = true
    }, 1000)
  }
})

onMounted(async () => {
  const gameId = route.params.gameId
  if (gameId) {
    try {
      await gameStore.getGame(gameId)
    } catch (err) {
      console.error('Failed to load game:', err)
      router.push('/dashboard')
    }
  }
})
</script>

<template>
  <div :class="cn('min-h-screen flex flex-col bg-background', props.class)">
    <!-- Header -->
    <header class="border-b bg-background/95 backdrop-blur sticky top-0 z-50">
      <div class="container flex h-14 items-center justify-between px-4">
        <div class="flex items-center gap-4">
          <Button variant="ghost" size="icon" @click="goHome">
            <ArrowLeft class="h-5 w-5" />
          </Button>
          <span class="font-bold text-lg">
            Bisca {{ gameState?.type === '9' ? 'de 9' : 'de 3' }}
          </span>
        </div>

        <div class="flex items-center gap-4 text-sm">
          <div class="flex items-center gap-1.5 bg-muted px-3 py-1 rounded-full">
            <Coins class="h-4 w-4 text-yellow-500" />
            <span class="font-medium">{{ authStore.currentUser?.coins ?? 0 }}</span>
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

      <!-- Error -->
      <div v-else-if="error" class="flex flex-col items-center justify-center h-full gap-4">
        <p class="text-destructive">{{ error }}</p>
        <Button @click="goHome">Back to Home</Button>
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
                :class="didWin ? 'bg-green-500/20' : 'bg-red-500/20'"
              >
                <Trophy v-if="didWin" class="w-10 h-10 text-green-500" />
                <Frown v-else class="w-10 h-10 text-red-500" />
              </div>
              <CardTitle class="text-2xl">
                {{ didWin ? 'You Win!' : gameState?.is_draw ? 'Draw!' : 'You Lose!' }}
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
                <Button class="flex-1 gap-2" @click="startNewGame">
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
