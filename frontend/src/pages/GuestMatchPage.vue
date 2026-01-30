<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { useGameStore } from '@/stores/game'
import GameBoard from '@/components/game/GameBoard.vue'
import { ArrowLeft, Trophy, Frown, RotateCcw, Home, UserPlus, Swords } from 'lucide-vue-next'

const props = defineProps({
  class: { type: null, required: false },
})

const router = useRouter()
const route = useRoute()
const gameStore = useGameStore()

const selectedCardId = ref(null)
const showGameResult = ref(false)
const showMatchResult = ref(false)

const matchState = computed(() => gameStore.guestMatch)
const loading = computed(() => gameStore.loading)
const error = computed(() => gameStore.error)

// Current game state from match
const currentGame = computed(() => matchState.value?.current_game)

// Game ended but match not over
const isGameOver = computed(() => currentGame.value?.game_over && !matchState.value?.match_over)

// Match is completely over
const isMatchOver = computed(() => matchState.value?.match_over)

// Did I win the current game?
const didWinGame = computed(() => {
  if (!currentGame.value) return false
  return currentGame.value.winner === 'guest'
})

// Did I win the match?
const didWinMatch = computed(() => {
  if (!matchState.value) return false
  return matchState.value.match_winner === 'guest'
})

// Marks
const myMarks = computed(() => matchState.value?.my_marks || 0)
const botMarks = computed(() => matchState.value?.opponent_marks || 0)
const marksToWin = computed(() => matchState.value?.marks_to_win || 4)

// Game number
const currentGameNumber = computed(() => {
  const historyLength = matchState.value?.games_history?.length || 0
  return historyLength + 1
})

const handlePlayCard = async (card) => {
  if (!matchState.value || loading.value) return

  try {
    await gameStore.playGuestMatchCard(matchState.value.id, card.id)
  } catch (err) {
    console.error('Failed to play card:', err)
  }
}

const handleContinue = async () => {
  if (!matchState.value || loading.value) return
  try {
    await gameStore.continueGuestMatch(matchState.value.id)
  } catch (err) {
    console.error('Failed to continue:', err)
  }
}

const startNextGame = async () => {
  showGameResult.value = false
  selectedCardId.value = null
  try {
    await gameStore.startNextGuestMatchGame(matchState.value.id)
  } catch (err) {
    console.error('Failed to start next game:', err)
  }
}

const startNewMatch = async () => {
  showMatchResult.value = false
  showGameResult.value = false
  selectedCardId.value = null
  try {
    await gameStore.createGuestMatch()
    router.push(`/play-match/${gameStore.guestMatch.id}`)
  } catch (err) {
    console.error('Failed to start new match:', err)
  }
}

const goHome = () => {
  gameStore.clearGuestMatch()
  router.push('/landing')
}

const goToRegister = () => {
  gameStore.clearGuestMatch()
  router.push('/register')
}

// Watch for game over (but not match over)
watch(isGameOver, (newVal) => {
  if (newVal) {
    setTimeout(() => {
      showGameResult.value = true
    }, 1000)
  }
})

// Watch for match over
watch(isMatchOver, (newVal) => {
  if (newVal) {
    setTimeout(() => {
      showGameResult.value = false
      showMatchResult.value = true
    }, 1000)
  }
})

onMounted(async () => {
  const matchId = route.params.matchId
  if (matchId) {
    try {
      await gameStore.getGuestMatch(matchId)
    } catch (err) {
      console.error('Failed to load match:', err)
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
            Bisca Match
            <span class="text-muted-foreground text-sm font-normal ml-2">(Guest)</span>
          </span>
        </div>

        <!-- Marks Display -->
        <div class="flex items-center gap-4">
          <div class="flex items-center gap-2 text-sm">
            <span class="font-medium">You:</span>
            <div class="flex gap-1">
              <div
                v-for="i in marksToWin"
                :key="i"
                :class="[
                  'w-3 h-3 rounded-full border-2',
                  i <= myMarks ? 'bg-green-500 border-green-500' : 'border-muted-foreground'
                ]"
              />
            </div>
          </div>
          <Swords class="h-4 w-4 text-muted-foreground" />
          <div class="flex items-center gap-2 text-sm">
            <div class="flex gap-1">
              <div
                v-for="i in marksToWin"
                :key="i"
                :class="[
                  'w-3 h-3 rounded-full border-2',
                  i <= botMarks ? 'bg-red-500 border-red-500' : 'border-muted-foreground'
                ]"
              />
            </div>
            <span class="font-medium">Bot</span>
          </div>
        </div>

        <div class="flex items-center gap-2">
          <span class="text-sm text-muted-foreground hidden sm:inline">Game {{ currentGameNumber }}</span>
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
      <div v-if="loading && !matchState" class="flex items-center justify-center h-64">
        <div class="text-center">
          <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-primary mx-auto mb-4"></div>
          <p class="text-muted-foreground">Loading match...</p>
        </div>
      </div>

      <!-- Error state -->
      <div v-else-if="error && !matchState" class="flex items-center justify-center h-64">
        <Card class="max-w-md">
          <CardContent class="pt-6 text-center">
            <p class="text-destructive mb-4">{{ error }}</p>
            <Button @click="goHome">Back to Home</Button>
          </CardContent>
        </Card>
      </div>

      <!-- Game Board -->
      <GameBoard
        v-else-if="currentGame"
        :game-state="currentGame"
        :is-bot-game="true"
        :loading="loading"
        @play-card="handlePlayCard"
        @continue="handleContinue"
      />

      <!-- Game Result Modal (individual game ended, match continues) -->
      <Teleport to="body">
        <Transition name="fade">
          <div
            v-if="showGameResult && isGameOver"
            class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
          >
            <Card class="w-full max-w-md mx-4 overflow-hidden">
              <CardHeader
                :class="[
                  'text-center py-6',
                  didWinGame ? 'bg-green-500/10' : currentGame?.is_draw ? 'bg-yellow-500/10' : 'bg-red-500/10',
                ]"
              >
                <div class="mx-auto mb-3">
                  <Trophy
                    v-if="didWinGame"
                    class="h-12 w-12 text-yellow-500"
                  />
                  <Frown
                    v-else-if="!currentGame?.is_draw"
                    class="h-12 w-12 text-red-500"
                  />
                  <div v-else class="h-12 w-12 text-yellow-500 flex items-center justify-center text-3xl">
                    🤝
                  </div>
                </div>
                <CardTitle class="text-xl">
                  {{ didWinGame ? 'Game Won!' : currentGame?.is_draw ? 'Draw!' : 'Game Lost!' }}
                </CardTitle>
                <p class="text-sm text-muted-foreground mt-1">Game {{ currentGameNumber - 1 }} Complete</p>
              </CardHeader>
              <CardContent class="py-6">
                <div class="grid grid-cols-2 gap-4 text-center mb-4">
                  <div>
                    <p class="text-sm text-muted-foreground">Your Points</p>
                    <p class="text-xl font-bold">{{ currentGame?.my_points || 0 }}</p>
                  </div>
                  <div>
                    <p class="text-sm text-muted-foreground">Bot Points</p>
                    <p class="text-xl font-bold">{{ currentGame?.opponent_points || 0 }}</p>
                  </div>
                </div>

                <!-- Match Score -->
                <div class="bg-muted/50 rounded-lg p-4 mb-4 text-center">
                  <p class="text-sm text-muted-foreground mb-2">Match Score</p>
                  <div class="flex items-center justify-center gap-4">
                    <div class="text-center">
                      <p class="text-2xl font-bold text-green-500">{{ myMarks }}</p>
                      <p class="text-xs text-muted-foreground">You</p>
                    </div>
                    <span class="text-muted-foreground">-</span>
                    <div class="text-center">
                      <p class="text-2xl font-bold text-red-500">{{ botMarks }}</p>
                      <p class="text-xs text-muted-foreground">Bot</p>
                    </div>
                  </div>
                  <p class="text-xs text-muted-foreground mt-2">First to {{ marksToWin }} wins</p>
                </div>

                <Button class="w-full gap-2" @click="startNextGame">
                  <RotateCcw class="h-4 w-4" />
                  Next Game
                </Button>
              </CardContent>
            </Card>
          </div>
        </Transition>
      </Teleport>

      <!-- Match Result Modal (match is over) -->
      <Teleport to="body">
        <Transition name="fade">
          <div
            v-if="showMatchResult && isMatchOver"
            class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
          >
            <Card class="w-full max-w-md mx-4 overflow-hidden">
              <CardHeader
                :class="[
                  'text-center py-8',
                  didWinMatch ? 'bg-green-500/10' : 'bg-red-500/10',
                ]"
              >
                <div class="mx-auto mb-4">
                  <Trophy
                    v-if="didWinMatch"
                    class="h-16 w-16 text-yellow-500"
                  />
                  <Frown
                    v-else
                    class="h-16 w-16 text-red-500"
                  />
                </div>
                <CardTitle class="text-2xl">
                  {{ didWinMatch ? 'Match Won!' : 'Match Lost!' }}
                </CardTitle>
              </CardHeader>
              <CardContent class="py-6">
                <!-- Final Match Score -->
                <div class="bg-muted/50 rounded-lg p-4 mb-6 text-center">
                  <p class="text-sm text-muted-foreground mb-2">Final Score</p>
                  <div class="flex items-center justify-center gap-6">
                    <div class="text-center">
                      <p class="text-3xl font-bold text-green-500">{{ myMarks }}</p>
                      <p class="text-sm text-muted-foreground">You</p>
                    </div>
                    <Swords class="h-6 w-6 text-muted-foreground" />
                    <div class="text-center">
                      <p class="text-3xl font-bold text-red-500">{{ botMarks }}</p>
                      <p class="text-sm text-muted-foreground">Bot</p>
                    </div>
                  </div>
                </div>

                <!-- Call to action for registration -->
                <div class="bg-muted/50 rounded-lg p-4 mb-6 text-center">
                  <p class="text-sm text-muted-foreground mb-2">
                    Want to play ranked matches against other players?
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
                  <Button class="flex-1 gap-2" @click="startNewMatch">
                    <RotateCcw class="h-4 w-4" />
                    New Match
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
