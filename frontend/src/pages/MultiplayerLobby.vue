<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useSocketStore } from '@/stores/socket'
import { useGameStore } from '@/stores/game'
import { useMatchStore } from '@/stores/match'
import { useAuthStore } from '@/stores/auth'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Users, Plus, Play, Trophy, Coins, RefreshCw, ArrowLeft, User, X } from 'lucide-vue-next'

const router = useRouter()
const socketStore = useSocketStore()
const gameStore = useGameStore()
const matchStore = useMatchStore()
const authStore = useAuthStore()

// State
const activeTab = ref('games')
const showCreateModal = ref(false)
const showCreateMatchModal = ref(false)
const createType = ref('3')
const matchStake = ref(3)

// Computed
const userCoins = computed(() => authStore.currentUser?.coins_balance || 0)
const myGames = computed(() => gameStore.myGames)
const availableGames = computed(() => gameStore.availableGames)
const myMatches = computed(() => matchStore.myMatches)
const availableMatches = computed(() => matchStore.availableMatches)
const potentialWinnings = computed(() => matchStore.calculateWinnings(matchStake.value))

// Methods
const refreshList = () => {
  console.log('[Lobby] Refreshing list')
  if (activeTab.value === 'games') {
    socketStore.emitGetGames()
  } else {
    socketStore.emitGetMatches()
  }
}

const createNewGame = () => {
  console.log('[Lobby] Creating new game')
  socketStore.emitCreateGame(createType.value)
  showCreateModal.value = false
}

const createNewMatch = () => {
  console.log('[Lobby] Creating new match with stake', matchStake.value)
  socketStore.emitCreateMatch(createType.value, matchStake.value)
  showCreateMatchModal.value = false
}

const joinGame = (game) => {
  console.log(`[Lobby] Joining game ${game.id}`)
  socketStore.emitJoinGame(game.id)
}

const joinMatch = (match) => {
  console.log(`[Lobby] Joining match ${match.id}`)
  socketStore.emitJoinMatch(match.id)
}

const cancelGame = (gameId) => {
  socketStore.emitCancelGame(gameId)
}

const cancelMatch = (matchId) => {
  socketStore.emitCancelMatch(matchId)
}

const getGameTypeName = (type) => {
  return type === '9' ? 'Bisca de 9' : 'Bisca de 3'
}

// Navigation callback - called when game is ready
const handleGameReady = (gameId) => {
  console.log(`[Lobby] handleGameReady called with gameId: ${gameId}`)
  router.push({ name: 'MultiplayerGame', params: { gameId: String(gameId) } })
}

// Navigation callback - called when match is ready
const handleMatchReady = (matchId) => {
  console.log(`[Lobby] handleMatchReady called with matchId: ${matchId}`)
  router.push({ name: 'MatchGame', params: { matchId: String(matchId) } })
}

// Watch tab changes to refresh appropriate list
watch(activeTab, (newTab) => {
  if (newTab === 'games') {
    socketStore.emitGetGames()
  } else {
    socketStore.emitGetMatches()
  }
})

// Lifecycle
onMounted(async () => {
  console.log('[Lobby] Mounted, setting up socket')

  // Refresh user data to get updated coin balance
  await authStore.refreshUser()

  // Initialize socket
  socketStore.initialize()

  // Set the callback for when game is ready
  socketStore.setOnGameReady(handleGameReady)
  socketStore.setOnMatchReady(handleMatchReady)

  // Ensure user is joined
  if (authStore.isLoggedIn && !socketStore.joined) {
    socketStore.emitJoin(authStore.currentUser)
  }

  // Fetch games list after small delay
  setTimeout(() => {
    refreshList()
  }, 200)
})

onUnmounted(() => {
  // Clear callback when leaving lobby
  socketStore.setOnGameReady(null)
  socketStore.setOnMatchReady(null)
})
</script>

<template>
  <div class="min-h-screen bg-background">
    <!-- Header -->
    <header class="border-b sticky top-0 z-50 bg-background/95 backdrop-blur">
      <div class="container flex h-16 items-center justify-between px-4 md:px-6">
        <div class="flex items-center gap-4">
          <Button variant="ghost" size="icon" @click="router.push('/dashboard')">
            <ArrowLeft class="h-5 w-5" />
          </Button>
          <div class="font-bold text-xl">Multiplayer Lobby</div>
        </div>

        <div class="flex items-center gap-4">
          <!-- Coins -->
          <div class="flex items-center gap-2 bg-muted px-3 py-1.5 rounded-full">
            <Coins class="h-5 w-5 text-yellow-500" />
            <span class="font-semibold">{{ userCoins }}</span>
          </div>
        </div>
      </div>
    </header>

    <main class="container px-4 py-8">
      <!-- Tabs -->
      <div class="flex gap-2 mb-6">
        <Button
          :variant="activeTab === 'games' ? 'default' : 'outline'"
          @click="activeTab = 'games'"
        >
          <Play class="h-4 w-4 mr-2" />
          Games
        </Button>
        <Button
          :variant="activeTab === 'matches' ? 'default' : 'outline'"
          @click="activeTab = 'matches'"
        >
          <Trophy class="h-4 w-4 mr-2" />
          Matches
        </Button>
      </div>

      <!-- Actions Bar -->
      <div class="flex flex-wrap gap-4 mb-6">
        <!-- Create Game (only show on games tab) -->
        <Button v-if="activeTab === 'games'" @click="showCreateModal = true" class="gap-2">
          <Plus class="h-4 w-4" />
          Create Game
        </Button>

        <!-- Create Match (only show on matches tab) -->
        <Button v-if="activeTab === 'matches'" @click="showCreateMatchModal = true" class="gap-2">
          <Plus class="h-4 w-4" />
          Create Match
        </Button>

        <!-- Refresh -->
        <Button variant="outline" size="icon" @click="refreshList">
          <RefreshCw class="h-4 w-4" />
        </Button>
      </div>

      <!-- My Games (waiting for opponent) -->
      <div v-if="activeTab === 'games' && myGames.length > 0" class="mb-8">
        <h3 class="text-lg font-semibold mb-4">My Games (Waiting for opponent)</h3>
        <div class="space-y-2">
          <Card v-for="game in myGames" :key="game.id" class="border-primary/50">
            <CardContent class="p-4">
              <div class="flex items-center justify-between">
                <div class="flex items-center gap-4">
                  <div
                    class="px-3 py-1 rounded-full text-sm font-medium"
                    :class="
                      game.type === '9'
                        ? 'bg-purple-500/10 text-purple-500'
                        : 'bg-blue-500/10 text-blue-500'
                    "
                  >
                    {{ getGameTypeName(game.type) }}
                  </div>
                  <span class="text-muted-foreground">Waiting for opponent...</span>
                </div>
                <Button variant="outline" size="sm" @click="cancelGame(game.id)">
                  <X class="h-4 w-4 mr-1" />
                  Cancel
                </Button>
              </div>
            </CardContent>
          </Card>
        </div>
      </div>

      <!-- Available Games -->
      <div v-if="activeTab === 'games'" class="space-y-4">
        <h3 class="text-lg font-semibold">Available Games</h3>

        <div v-if="availableGames.length === 0" class="text-center py-12">
          <Users class="h-12 w-12 mx-auto text-muted-foreground mb-4" />
          <p class="text-lg font-medium">No games available</p>
          <p class="text-muted-foreground mb-4">Create a game or wait for others to join</p>
          <Button @click="showCreateModal = true">Create Game</Button>
        </div>

        <Card
          v-for="game in availableGames"
          :key="game.id"
          class="hover:border-primary/50 transition-colors"
        >
          <CardContent class="p-4">
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-4">
                <!-- Game Type Badge -->
                <div
                  class="px-3 py-1 rounded-full text-sm font-medium"
                  :class="
                    game.type === '9'
                      ? 'bg-purple-500/10 text-purple-500'
                      : 'bg-blue-500/10 text-blue-500'
                  "
                >
                  {{ getGameTypeName(game.type) }}
                </div>

                <!-- Host Info -->
                <div class="flex items-center gap-2">
                  <User class="h-4 w-4 text-muted-foreground" />
                  <span>{{ game.player1?.nickname || game.player1?.name }}</span>
                </div>
              </div>

              <div class="flex items-center gap-4">
                <!-- Entry Fee -->
                <div class="flex items-center gap-1 text-muted-foreground">
                  <Coins class="h-4 w-4 text-yellow-500" />
                  <span class="text-sm">2 coins</span>
                </div>

                <Button @click="joinGame(game)" :disabled="userCoins < 2">Join Game</Button>
              </div>
            </div>
          </CardContent>
        </Card>
      </div>

      <!-- Matches List -->
      <div v-if="activeTab === 'matches'" class="space-y-4">
        <!-- My Matches (waiting for opponent) -->
        <div v-if="myMatches.length > 0" class="mb-8">
          <h3 class="text-lg font-semibold mb-4">My Matches (Waiting for opponent)</h3>
          <div class="space-y-2">
            <Card v-for="match in myMatches" :key="match.id" class="border-primary/50">
              <CardContent class="p-4">
                <div class="flex items-center justify-between">
                  <div class="flex items-center gap-4">
                    <div
                      class="px-3 py-1 rounded-full text-sm font-medium"
                      :class="
                        match.type === '9'
                          ? 'bg-purple-500/10 text-purple-500'
                          : 'bg-blue-500/10 text-blue-500'
                      "
                    >
                      {{ getGameTypeName(match.type) }}
                    </div>
                    <div class="flex items-center gap-1 text-amber-500">
                      <Coins class="h-4 w-4" />
                      <span class="font-medium">{{ match.stake }} coins</span>
                    </div>
                    <span class="text-muted-foreground">Waiting for opponent...</span>
                  </div>
                  <Button variant="outline" size="sm" @click="cancelMatch(match.id)">
                    <X class="h-4 w-4 mr-1" />
                    Cancel
                  </Button>
                </div>
              </CardContent>
            </Card>
          </div>
        </div>

        <h3 class="text-lg font-semibold">Available Matches</h3>

        <div v-if="availableMatches.length === 0" class="text-center py-12">
          <Trophy class="h-12 w-12 mx-auto text-muted-foreground mb-4" />
          <p class="text-lg font-medium">No matches available</p>
          <p class="text-muted-foreground mb-4">Create a match or wait for others!</p>
          <Button @click="showCreateMatchModal = true">Create Match</Button>
        </div>

        <Card
          v-for="match in availableMatches"
          :key="match.id"
          class="hover:border-primary/50 transition-colors"
        >
          <CardContent class="p-4">
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-4">
                <!-- Match Type Badge -->
                <div
                  class="px-3 py-1 rounded-full text-sm font-medium"
                  :class="
                    match.type === '9'
                      ? 'bg-purple-500/10 text-purple-500'
                      : 'bg-blue-500/10 text-blue-500'
                  "
                >
                  {{ getGameTypeName(match.type) }}
                </div>

                <!-- Host Info -->
                <div class="flex items-center gap-2">
                  <User class="h-4 w-4 text-muted-foreground" />
                  <span>{{ match.player1?.nickname || match.player1?.name }}</span>
                </div>
              </div>

              <div class="flex items-center gap-4">
                <!-- Stake -->
                <div class="flex items-center gap-1 text-amber-500">
                  <Coins class="h-4 w-4" />
                  <span class="font-medium">{{ match.stake }} coins</span>
                </div>

                <!-- First to 4 marks badge -->
                <div class="px-2 py-1 bg-green-500/10 text-green-600 rounded text-xs font-medium">
                  First to 4 marks
                </div>

                <Button @click="joinMatch(match)" :disabled="userCoins < match.stake">
                  Join Match
                </Button>
              </div>
            </div>
          </CardContent>
        </Card>
      </div>
    </main>

    <!-- Create Game Modal -->
    <Teleport to="body">
      <div
        v-if="showCreateModal"
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showCreateModal = false"
      >
        <Card class="w-full max-w-md">
          <CardHeader>
            <CardTitle>Create New Game</CardTitle>
          </CardHeader>
          <CardContent class="space-y-4">
            <!-- Game Type -->
            <div>
              <label class="text-sm font-medium mb-2 block">Game Type</label>
              <div class="flex gap-2">
                <Button
                  :variant="createType === '3' ? 'default' : 'outline'"
                  @click="createType = '3'"
                  class="flex-1"
                >
                  Bisca de 3
                </Button>
                <Button
                  :variant="createType === '9' ? 'default' : 'outline'"
                  @click="createType = '9'"
                  class="flex-1"
                >
                  Bisca de 9
                </Button>
              </div>
            </div>

            <!-- Entry Fee Notice -->
            <div class="flex items-center gap-2 p-3 bg-muted rounded-lg">
              <Coins class="h-5 w-5 text-yellow-500" />
              <span class="text-sm">Entry fee: 2 coins</span>
            </div>

            <!-- Actions -->
            <div class="flex gap-2 pt-4">
              <Button variant="outline" @click="showCreateModal = false" class="flex-1">
                Cancel
              </Button>
              <Button @click="createNewGame" :disabled="userCoins < 2" class="flex-1">
                Create Game
              </Button>
            </div>
          </CardContent>
        </Card>
      </div>
    </Teleport>

    <!-- Create Match Modal -->
    <Teleport to="body">
      <div
        v-if="showCreateMatchModal"
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showCreateMatchModal = false"
      >
        <Card class="w-full max-w-md">
          <CardHeader>
            <CardTitle>Create New Match</CardTitle>
          </CardHeader>
          <CardContent class="space-y-4">
            <!-- Game Type -->
            <div>
              <label class="text-sm font-medium mb-2 block">Game Type</label>
              <div class="flex gap-2">
                <Button
                  :variant="createType === '3' ? 'default' : 'outline'"
                  @click="createType = '3'"
                  class="flex-1"
                >
                  Bisca de 3
                </Button>
                <Button
                  :variant="createType === '9' ? 'default' : 'outline'"
                  @click="createType = '9'"
                  class="flex-1"
                >
                  Bisca de 9
                </Button>
              </div>
            </div>

            <!-- Stake Input -->
            <div>
              <label class="text-sm font-medium mb-2 block">Stake (3-100 coins)</label>
              <div class="flex items-center gap-4">
                <input
                  type="range"
                  v-model.number="matchStake"
                  min="3"
                  max="100"
                  class="flex-1"
                />
                <div class="w-20 text-center">
                  <span class="font-bold text-lg">{{ matchStake }}</span>
                  <Coins class="inline h-4 w-4 ml-1 text-yellow-500" />
                </div>
              </div>
            </div>

            <!-- Match Info -->
            <div class="p-3 bg-muted rounded-lg space-y-2">
              <div class="flex justify-between text-sm">
                <span class="text-muted-foreground">Your stake:</span>
                <span class="font-medium">{{ matchStake }} coins</span>
              </div>
              <div class="flex justify-between text-sm">
                <span class="text-muted-foreground">First to:</span>
                <span class="font-medium">4 marks</span>
              </div>
              <div class="flex justify-between text-sm">
                <span class="text-muted-foreground">Platform fee:</span>
                <span class="font-medium">1 coin</span>
              </div>
              <div class="border-t pt-2 mt-2 flex justify-between">
                <span class="text-muted-foreground">Winner receives:</span>
                <span class="font-bold text-green-500">{{ potentialWinnings }} coins</span>
              </div>
            </div>

            <!-- Actions -->
            <div class="flex gap-2 pt-4">
              <Button variant="outline" @click="showCreateMatchModal = false" class="flex-1">
                Cancel
              </Button>
              <Button
                @click="createNewMatch"
                :disabled="userCoins < matchStake"
                class="flex-1"
              >
                Create Match
              </Button>
            </div>
          </CardContent>
        </Card>
      </div>
    </Teleport>
  </div>
</template>
