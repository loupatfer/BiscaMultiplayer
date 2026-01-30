<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { useGameStore } from '@/stores/game'
import GameBoard from '@/components/game/GameBoard.vue'
import { ArrowLeft, Trophy, Frown, RotateCcw, Home, UserPlus } from 'lucide-vue-next'

const props = defineProps({
  class: { type: null, required: false },
})

const router = useRouter()
const route = useRoute()
const gameStore = useGameStore()

const selectedCardId = ref(null)
const showResult = ref(false)

const gameState = computed(() => gameStore.guestGame)
const loading = computed(() => gameStore.loading)
const error = computed(() => gameStore.error)

const isGameOver = computed(() => gameState.value?.game_over)
const didWin = computed(() => {
  if (!gameState.value) return false
  return gameState.value.winner === 'guest'
})

const handlePlayCard = async (card) => {
  if (!gameState.value || loading.value) return

  try {
    await gameStore.playGuestCard(gameState.value.id, card.id)
  } catch (err) {
    console.error('Failed to play card:', err)
  }
}

const startNewGame = async () => {
  showResult.value = false
  selectedCardId.value = null
  try {
    await gameStore.createGuestGame(gameState.value?.type || '3')
    router.push(`/play/${gameStore.guestGame.id}`)
  } catch (err) {
    console.error('Failed to start new game:', err)
  }
}

const goHome = () => {
  gameStore.clearGuestGame()
  router.push('/landing')
}

const goToRegister = () => {
  gameStore.clearGuestGame()
  router.push('/register')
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
      await gameStore.getGuestGame(gameId)
    } catch (err) {
      console.error('Failed to load game:', err)
      router.push('/landing')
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
            <span class="text-muted-foreground text-sm font-normal ml-2">(Guest)</span>
          </span>
        </div>

        <div class="flex items-center gap-2">
          <Button variant="outline" size="sm" @click="goToRegister" class="gap-2">
            <UserPlus class="h-4 w-4" />
            <span class="hidden sm:inline">Create Account</span>
          </Button>
        </div>
      </div>
    </header>

    <!-- Main Content -->
    <main class="flex-1 container px-4 py-4 max-w-4xl mx-auto">
      <!-- Loading state -->
      <div v-if="loading && !gameState" class="flex items-center justify-center h-64">
        <div class="text-center">
          <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-primary mx-auto mb-4"></div>
          <p class="text-muted-foreground">Loading game...</p>
        </div>
      </div>

      <!-- Error state -->
      <div v-else-if="error && !gameState" class="flex items-center justify-center h-64">
        <Card class="max-w-md">
          <CardContent class="pt-6 text-center">
            <p class="text-destructive mb-4">{{ error }}</p>
            <Button @click="goHome">Back to Home</Button>
          </CardContent>
        </Card>
      </div>

      <!-- Game Board -->
      <GameBoard
        v-else-if="gameState"
        :game-state="gameState"
        :is-bot-game="true"
        :loading="loading"
        @play-card="handlePlayCard"
        @continue="gameStore.continueGuestGame(gameState.id)"
      />

      <!-- Result Modal -->
      <Teleport to="body">
        <Transition name="fade">
          <div
            v-if="showResult && isGameOver"
            class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
          >
            <Card class="w-full max-w-md mx-4 overflow-hidden">
              <CardHeader
                :class="[
                  'text-center py-8',
                  didWin ? 'bg-green-500/10' : gameState?.is_draw ? 'bg-yellow-500/10' : 'bg-red-500/10',
                ]"
              >
                <div class="mx-auto mb-4">
                  <Trophy
                    v-if="didWin"
                    class="h-16 w-16 text-yellow-500"
                  />
                  <Frown
                    v-else-if="!gameState?.is_draw"
                    class="h-16 w-16 text-red-500"
                  />
                  <div v-else class="h-16 w-16 text-yellow-500 flex items-center justify-center text-4xl">
                    🤝
                  </div>
                </div>
                <CardTitle class="text-2xl">
                  {{ didWin ? 'You Won!' : gameState?.is_draw ? 'It\'s a Draw!' : 'Bot Won!' }}
                </CardTitle>
              </CardHeader>
              <CardContent class="py-6">
                <div class="grid grid-cols-2 gap-4 text-center mb-6">
                  <div>
                    <p class="text-sm text-muted-foreground">Your Points</p>
                    <p class="text-2xl font-bold">{{ gameState?.my_points || 0 }}</p>
                  </div>
                  <div>
                    <p class="text-sm text-muted-foreground">Bot Points</p>
                    <p class="text-2xl font-bold">{{ gameState?.opponent_points || 0 }}</p>
                  </div>
                </div>

                <!-- Call to action for registration -->
                <div class="bg-muted/50 rounded-lg p-4 mb-6 text-center">
                  <p class="text-sm text-muted-foreground mb-2">
                    Want to save your progress and play against others?
                  </p>
                  <Button @click="goToRegister" variant="default" class="gap-2">
                    <UserPlus class="h-4 w-4" />
                    Create Free Account
                  </Button>
                </div>

                <div class="flex gap-3">
                  <Button variant="outline" class="flex-1 gap-2" @click="goHome">
                    <Home class="h-4 w-4" />
                    Home
                  </Button>
                  <Button class="flex-1 gap-2" @click="startNewGame">
                    <RotateCcw class="h-4 w-4" />
                    Play Again
                  </Button>
                </div>
              </CardContent>
            </Card>
          </div>
        </Transition>
      </Teleport>
    </main>
  </div>
</template>

<style scoped>
.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.3s ease;
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}
</style>
