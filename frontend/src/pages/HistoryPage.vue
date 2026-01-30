<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { useAPIStore } from '@/stores/api'
import { useAuthStore } from '@/stores/auth'
import {
  ArrowLeft,
  Gamepad2,
  Target,
  Trophy,
  Frown,
  Minus,
  Flag,
  ChevronLeft,
  ChevronRight,
  HandMetal,
} from 'lucide-vue-next'

const props = defineProps({
  class: { type: null, required: false },
})

const router = useRouter()
const apiStore = useAPIStore()
const authStore = useAuthStore()

const loading = ref(true)
const activeTab = ref('games') // 'games' or 'matches'
const games = ref([])
const matches = ref([])
const gamesPage = ref(1)
const matchesPage = ref(1)
const gamesTotalPages = ref(1)
const matchesTotalPages = ref(1)

const fetchGames = async (page = 1) => {
  loading.value = true
  try {
    const response = await apiStore.getGameHistory(page)
    games.value = response.data.data || []
    gamesPage.value = response.data.current_page || 1
    gamesTotalPages.value = response.data.last_page || 1
  } catch (err) {
    console.error('Failed to fetch game history:', err)
    games.value = []
  } finally {
    loading.value = false
  }
}

const fetchMatches = async (page = 1) => {
  loading.value = true
  try {
    const response = await apiStore.getMatchHistory(page)
    matches.value = response.data.data || []
    matchesPage.value = response.data.current_page || 1
    matchesTotalPages.value = response.data.last_page || 1
  } catch (err) {
    console.error('Failed to fetch match history:', err)
    matches.value = []
  } finally {
    loading.value = false
  }
}

const switchTab = (tab) => {
  activeTab.value = tab
  if (tab === 'games' && games.value.length === 0) {
    fetchGames()
  } else if (tab === 'matches' && matches.value.length === 0) {
    fetchMatches()
  }
}

const getOutcome = (item, type) => {
  if (type === 'games') {
    if (item.is_draw)
      return { label: 'Draw', icon: Minus, color: 'text-yellow-500', bg: 'bg-yellow-500/10' }
    if (item.winner_user_id === item.player1_user_id) {
      return item.player1_user_id === getCurrentUserId()
        ? { label: 'Win', icon: Trophy, color: 'text-green-500', bg: 'bg-green-500/10' }
        : { label: 'Loss', icon: Frown, color: 'text-red-500', bg: 'bg-red-500/10' }
    } else {
      return item.player2_user_id === getCurrentUserId()
        ? { label: 'Win', icon: Trophy, color: 'text-green-500', bg: 'bg-green-500/10' }
        : { label: 'Loss', icon: Frown, color: 'text-red-500', bg: 'bg-red-500/10' }
    }
  } else {
    // Matches
    const isPlayer1 = item.player1_user_id === getCurrentUserId()
    const myMarks = isPlayer1 ? item.player1_marks : item.player2_marks
    const oppMarks = isPlayer1 ? item.player2_marks : item.player1_marks
    if (myMarks > oppMarks) {
      return { label: 'Win', icon: Trophy, color: 'text-green-500', bg: 'bg-green-500/10' }
    } else {
      return { label: 'Loss', icon: Frown, color: 'text-red-500', bg: 'bg-red-500/10' }
    }
  }
}

const getCurrentUserId = () => {
  // Get the current logged-in user's ID
  return authStore.currentUser?.id
}

const getOpponent = (item) => {
  // Return opponent name - check if current user is player1 or player2
  const currentUserId = getCurrentUserId()
  if (item.player1_user_id === currentUserId) {
    // Current user is player1, opponent is player2
    return item.player2?.nickname || item.player2?.name || 'Bot'
  } else {
    // Current user is player2, opponent is player1
    return item.player1?.nickname || item.player1?.name || 'Bot'
  }
}

const formatDate = (dateStr) => {
  if (!dateStr) return '-'
  const date = new Date(dateStr)
  return date.toLocaleDateString('pt-PT', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

const formatDuration = (seconds) => {
  if (!seconds) return '-'
  const mins = Math.floor(seconds / 60)
  const secs = Math.floor(seconds % 60)
  return `${mins}m ${secs}s`
}

const isCapote = (item) => {
  const p1 = item.player1_points || 0
  const p2 = item.player2_points || 0
  return (p1 === 120 && p2 === 0) || (p2 === 120 && p1 === 0)
}

const isBandeira = (item) => {
  const p1 = item.player1_points || 0
  const p2 = item.player2_points || 0
  return (p1 >= 90 && p2 <= 30) || (p2 >= 90 && p1 <= 30)
}

const isForfeit = (item) => {
  return item.custom?.is_forfeit === true
}

onMounted(() => {
  fetchGames()
})
</script>

<template>
  <div :class="cn('flex-1 bg-background', props.class)">
    <main class="container px-4 py-8 mx-auto max-w-4xl">
      <!-- Header -->
      <div class="flex items-center gap-4 mb-8">
        <Button variant="ghost" size="icon" @click="router.back()">
          <ArrowLeft class="h-5 w-5" />
        </Button>
        <div>
          <h1 class="text-2xl font-bold">Game History</h1>
          <p class="text-muted-foreground text-sm">Your multiplayer games and matches</p>
        </div>
      </div>

      <!-- Tabs -->
      <div class="flex gap-2 mb-6">
        <Button
          :variant="activeTab === 'games' ? 'default' : 'outline'"
          class="gap-2"
          @click="switchTab('games')"
        >
          <Gamepad2 class="w-4 h-4" />
          Games
        </Button>
        <Button
          :variant="activeTab === 'matches' ? 'default' : 'outline'"
          class="gap-2"
          @click="switchTab('matches')"
        >
          <Target class="w-4 h-4" />
          Matches
        </Button>
      </div>

      <!-- Loading -->
      <div v-if="loading" class="flex justify-center py-12">
        <div
          class="animate-spin w-8 h-8 border-2 border-primary border-t-transparent rounded-full"
        ></div>
      </div>

      <!-- Games Tab -->
      <div v-else-if="activeTab === 'games'">
        <div v-if="games.length === 0" class="py-12 text-center text-muted-foreground">
          No game history yet. Play some multiplayer games!
        </div>
        <div v-else class="space-y-3">
          <Card v-for="game in games" :key="game.id" class="hover:shadow-md transition-shadow">
            <CardContent class="p-4">
              <div class="flex items-center gap-4">
                <!-- Outcome -->
                <div
                  class="w-16 h-16 rounded-lg flex flex-col items-center justify-center"
                  :class="getOutcome(game, 'games').bg"
                >
                  <component
                    :is="getOutcome(game, 'games').icon"
                    class="w-6 h-6"
                    :class="getOutcome(game, 'games').color"
                  />
                  <span class="text-xs font-medium" :class="getOutcome(game, 'games').color">
                    {{ getOutcome(game, 'games').label }}
                  </span>
                </div>

                <!-- Details -->
                <div class="flex-1 min-w-0">
                  <div class="flex items-center gap-2 mb-1">
                    <span class="font-medium">vs {{ getOpponent(game) }}</span>
                    <span class="text-xs px-2 py-0.5 bg-muted rounded">
                      Bisca {{ game.type === '9' ? 'de 9' : 'de 3' }}
                    </span>
                    <span
                      v-if="game.is_draw"
                      class="text-xs px-2 py-0.5 bg-gray-500/20 text-gray-600 rounded font-medium"
                    >
                      Draw
                    </span>
                    <span
                      v-else-if="isCapote(game)"
                      class="text-xs px-2 py-0.5 bg-yellow-500/20 text-yellow-600 rounded font-medium"
                    >
                      Capote
                    </span>
                    <span
                      v-else-if="isBandeira(game)"
                      class="text-xs px-2 py-0.5 bg-amber-500/20 text-amber-600 rounded font-medium"
                    >
                      Bandeira
                    </span>
                    <span
                      v-if="isForfeit(game)"
                      class="text-xs px-2 py-0.5 bg-red-500/20 text-red-600 rounded font-medium flex items-center gap-1"
                    >
                      <HandMetal class="w-3 h-3" />
                      Forfeit
                    </span>
                  </div>
                  <div class="flex items-center gap-4 text-sm text-muted-foreground">
                    <span>{{ formatDate(game.ended_at) }}</span>
                    <span>{{ formatDuration(game.total_time) }}</span>
                    <span>{{ game.player1_points || 0 }} - {{ game.player2_points || 0 }} pts</span>
                  </div>
                </div>
              </div>
            </CardContent>
          </Card>

          <!-- Pagination -->
          <div v-if="gamesTotalPages > 1" class="flex justify-center gap-2 mt-6">
            <Button
              variant="outline"
              size="sm"
              :disabled="gamesPage <= 1"
              @click="fetchGames(gamesPage - 1)"
            >
              <ChevronLeft class="w-4 h-4" />
            </Button>
            <span class="px-4 py-2 text-sm">{{ gamesPage }} / {{ gamesTotalPages }}</span>
            <Button
              variant="outline"
              size="sm"
              :disabled="gamesPage >= gamesTotalPages"
              @click="fetchGames(gamesPage + 1)"
            >
              <ChevronRight class="w-4 h-4" />
            </Button>
          </div>
        </div>
      </div>

      <!-- Matches Tab -->
      <div v-else-if="activeTab === 'matches'">
        <div v-if="matches.length === 0" class="py-12 text-center text-muted-foreground">
          No match history yet. Play some multiplayer matches!
        </div>
        <div v-else class="space-y-3">
          <Card v-for="match in matches" :key="match.id" class="hover:shadow-md transition-shadow">
            <CardContent class="p-4">
              <div class="flex items-center gap-4">
                <!-- Outcome -->
                <div
                  class="w-16 h-16 rounded-lg flex flex-col items-center justify-center"
                  :class="getOutcome(match, 'matches').bg"
                >
                  <component
                    :is="getOutcome(match, 'matches').icon"
                    class="w-6 h-6"
                    :class="getOutcome(match, 'matches').color"
                  />
                  <span class="text-xs font-medium" :class="getOutcome(match, 'matches').color">
                    {{ getOutcome(match, 'matches').label }}
                  </span>
                </div>

                <!-- Details -->
                <div class="flex-1 min-w-0">
                  <div class="flex items-center gap-2 mb-1">
                    <span class="font-medium">vs {{ getOpponent(match) }}</span>
                    <span class="text-xs px-2 py-0.5 bg-muted rounded">
                      Bisca {{ match.type === '9' ? 'de 9' : 'de 3' }}
                    </span>
                    <span
                      class="text-xs px-2 py-0.5 bg-primary/20 text-primary rounded font-medium"
                    >
                      {{ match.stake }} coins
                    </span>
                    <span
                      v-if="isForfeit(match)"
                      class="text-xs px-2 py-0.5 bg-red-500/20 text-red-600 rounded font-medium flex items-center gap-1"
                    >
                      <HandMetal class="w-3 h-3" />
                      Forfeit
                    </span>
                  </div>
                  <div class="flex items-center gap-4 text-sm text-muted-foreground">
                    <span>{{ formatDate(match.ended_at) }}</span>
                    <span>{{ formatDuration(match.total_time) }}</span>
                    <span class="font-medium"
                      >{{ match.player1_marks || 0 }} - {{ match.player2_marks || 0 }} marks</span
                    >
                  </div>
                </div>
              </div>
            </CardContent>
          </Card>

          <!-- Pagination -->
          <div v-if="matchesTotalPages > 1" class="flex justify-center gap-2 mt-6">
            <Button
              variant="outline"
              size="sm"
              :disabled="matchesPage <= 1"
              @click="fetchMatches(matchesPage - 1)"
            >
              <ChevronLeft class="w-4 h-4" />
            </Button>
            <span class="px-4 py-2 text-sm">{{ matchesPage }} / {{ matchesTotalPages }}</span>
            <Button
              variant="outline"
              size="sm"
              :disabled="matchesPage >= matchesTotalPages"
              @click="fetchMatches(matchesPage + 1)"
            >
              <ChevronRight class="w-4 h-4" />
            </Button>
          </div>
        </div>
      </div>

      <!-- Links -->
      <div class="flex justify-center gap-4 mt-8">
        <Button variant="outline" class="gap-2" @click="router.push('/leaderboards')">
          <Trophy class="w-4 h-4" />
          View Leaderboards
        </Button>
      </div>
    </main>
  </div>
</template>
