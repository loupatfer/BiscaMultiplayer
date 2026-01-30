<script setup>
import { ref, onMounted, watch, computed, inject } from 'vue'
import { useRouter } from 'vue-router'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { Badge } from '@/components/ui/badge'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import {
  ArrowLeft,
  Gamepad2,
  Target,
  Trophy,
  FilterX,
  ChevronLeft,
  ChevronRight,
  HandMetal,
  Clock,
  Calendar,
} from 'lucide-vue-next'
import axios from 'axios'

const props = defineProps({
  class: { type: null, required: false },
})

const router = useRouter()
const API_BASE_URL = inject('apiBaseURL')

const loading = ref(true)
const activeTab = ref('games')
const games = ref([])
const matches = ref([])
const gamesPage = ref(1)
const matchesPage = ref(1)
const gamesTotalPages = ref(1)
const matchesTotalPages = ref(1)
const gamesTotal = ref(0)
const matchesTotal = ref(0)

// Filters
const filters = ref({
  status: '',
  type: '',
  resultType: '', // 'capote', 'bandeira', 'normal', ''
  forfeit: '', // '', 'true', 'false'
})

const hasActiveFilters = computed(() => {
  return (
    filters.value.status !== '' ||
    filters.value.type !== '' ||
    filters.value.resultType !== '' ||
    filters.value.forfeit !== ''
  )
})

const getCleanParams = (page) => {
  const params = { page }
  if (filters.value.status) params.status = filters.value.status
  if (filters.value.type) params.type = filters.value.type
  if (filters.value.resultType) params.resultType = filters.value.resultType
  if (filters.value.forfeit) params.forfeit = filters.value.forfeit
  return params
}

const fetchGames = async (page = 1) => {
  loading.value = true
  try {
    const params = getCleanParams(page)
    const response = await axios.get(`${API_BASE_URL}/admin/games`, { params })
    games.value = response.data.data || []
    gamesPage.value = response.data.current_page || 1
    gamesTotalPages.value = response.data.last_page || 1
    gamesTotal.value = response.data.total || 0
  } catch (err) {
    console.error('Failed to fetch admin games:', err)
    games.value = []
  } finally {
    loading.value = false
  }
}

const fetchMatches = async (page = 1) => {
  loading.value = true
  try {
    const params = getCleanParams(page)
    const response = await axios.get(`${API_BASE_URL}/admin/matches`, { params })
    matches.value = response.data.data || []
    matchesPage.value = response.data.current_page || 1
    matchesTotalPages.value = response.data.last_page || 1
    matchesTotal.value = response.data.total || 0
  } catch (err) {
    console.error('Failed to fetch admin matches:', err)
    matches.value = []
  } finally {
    loading.value = false
  }
}

const switchTab = (tab) => {
  activeTab.value = tab
  if (tab === 'games') {
    fetchGames()
  } else {
    fetchMatches()
  }
}

const resetFilters = () => {
  filters.value = { status: '', type: '', resultType: '', forfeit: '' }
  if (activeTab.value === 'games') {
    fetchGames()
  } else {
    fetchMatches()
  }
}

const getStatusColor = (status) => {
  switch (status?.toLowerCase()) {
    case 'playing':
      return 'secondary' // or a specific blue/yellow if available
    case 'ended':
      return 'default' // primary
    case 'interrupted':
      return 'destructive'
    default:
      return 'outline'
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

// Watchers
watch(
  [
    () => filters.value.status,
    () => filters.value.type,
    () => filters.value.resultType,
    () => filters.value.forfeit,
  ],
  () => {
    if (activeTab.value === 'games') fetchGames()
    else fetchMatches()
  },
)

onMounted(() => {
  fetchGames()
})
</script>

<template>
  <div :class="cn('flex-1 bg-background flex flex-col', props.class)">
    <div class="border-b">
      <div class="container mx-auto px-4 py-4 flex items-center justify-between">
        <div class="flex items-center gap-4">
          <Button variant="ghost" size="icon" @click="router.push('/admin')">
            <ArrowLeft class="h-5 w-5" />
          </Button>
          <div>
            <h1 class="text-xl font-bold tracking-tight">Game History</h1>
            <p class="text-muted-foreground text-sm">
              Manage and view all multiplayer games and matches
            </p>
          </div>
        </div>
        <div class="flex items-center gap-2 bg-muted/50 p-1 rounded-lg">
          <Button
            size="sm"
            :variant="activeTab === 'games' ? 'secondary' : 'ghost'"
            class="gap-2 px-4 shadow-sm"
            @click="switchTab('games')"
          >
            <Gamepad2 class="w-4 h-4" />
            Games
          </Button>
          <Button
            size="sm"
            :variant="activeTab === 'matches' ? 'secondary' : 'ghost'"
            class="gap-2 px-4 shadow-sm"
            @click="switchTab('matches')"
          >
            <Target class="w-4 h-4" />
            Matches
          </Button>
        </div>
      </div>
    </div>

    <!-- Filters Toolbar -->
    <div class="container mx-auto px-4 py-4 space-y-4">
      <div class="flex flex-wrap items-center gap-3">
        <select
          v-model="filters.status"
          class="h-9 rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
        >
          <option value="">All Status</option>
          <option value="Ended">Ended</option>
          <option value="Playing">Playing</option>
          <option value="Interrupted">Interrupted</option>
        </select>

        <select
          v-model="filters.type"
          class="h-9 rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
        >
          <option value="">All Types</option>
          <option value="3">Bisca de 3</option>
          <option value="9">Bisca de 9</option>
        </select>

        <select
          v-model="filters.resultType"
          class="h-9 rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
        >
          <option value="">All Results</option>
          <option value="capote">Capote</option>
          <option value="bandeira" v-if="activeTab === 'games'">Bandeira</option>
          <option value="draw" v-if="activeTab === 'games'">Draw</option>
          <option value="normal">Normal</option>
        </select>

        <select
          v-model="filters.forfeit"
          class="h-9 rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
        >
          <option value="">All Endings</option>
          <option value="true">Forfeit Only</option>
          <option value="false">No Forfeit</option>
        </select>

        <Button
          v-if="hasActiveFilters"
          variant="ghost"
          size="sm"
          class="gap-2 text-muted-foreground hover:text-foreground ml-auto"
          @click="resetFilters"
        >
          <FilterX class="w-4 h-4" />
          Clear filters
        </Button>
      </div>

      <!-- Games View -->
      <div v-if="activeTab === 'games'" class="space-y-4">
        <div class="rounded-md border bg-card">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead class="w-[180px]">Date</TableHead>
                <TableHead>Players</TableHead>
                <TableHead>Type</TableHead>
                <TableHead>Score</TableHead>
                <TableHead>Winner</TableHead>
                <TableHead>Status</TableHead>
                <TableHead class="text-right">Duration</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-if="loading">
                <TableCell colspan="7" class="h-24 text-center">
                  <div class="flex justify-center items-center gap-2 text-muted-foreground">
                    Loading data...
                  </div>
                </TableCell>
              </TableRow>
              <TableRow v-else-if="games.length === 0">
                <TableCell colspan="7" class="h-24 text-center text-muted-foreground">
                  No games found.
                </TableCell>
              </TableRow>
              <TableRow v-else v-for="game in games" :key="game.id">
                <TableCell class="font-medium text-xs text-muted-foreground">
                  <div>{{ formatDate(game.ended_at || game.began_at).split(',')[0] }}</div>
                  <div class="opacity-70">
                    {{ formatDate(game.ended_at || game.began_at).split(',')[1] }}
                  </div>
                </TableCell>
                <TableCell>
                  <div class="flex flex-col gap-0.5 text-sm">
                    <span :class="{ 'font-semibold': game.winner_user_id === game.player1?.id }">
                      {{ game.player1?.nickname || 'Player 1' }}
                    </span>
                    <span :class="{ 'font-semibold': game.winner_user_id === game.player2?.id }">
                      {{ game.player2?.nickname || 'Player 2' }}
                    </span>
                  </div>
                </TableCell>
                <TableCell>
                  <div class="flex items-center gap-2">
                    <Badge variant="outline" class="font-normal">
                      Bisca {{ game.type === '9' ? '9' : '3' }}
                    </Badge>
                  </div>
                </TableCell>
                <TableCell>
                  <div class="flex flex-col gap-0.5 text-sm">
                    <span>{{ game.player1_points || 0 }} pts</span>
                    <span>{{ game.player2_points || 0 }} pts</span>
                  </div>
                </TableCell>
                <TableCell>
                  <div class="flex items-center gap-2">
                    <Trophy v-if="game.winner_user_id" class="w-3.5 h-3.5 text-amber-500" />
                    <span class="text-sm font-medium">
                      {{
                        game.is_draw
                          ? 'Draw'
                          : game.winner_user_id
                            ? game.winner_user_id === game.player1?.id
                              ? game.player1?.nickname
                              : game.player2?.nickname
                            : '-'
                      }}
                    </span>
                  </div>
                </TableCell>
                <TableCell>
                  <div class="flex gap-1.5 flex-wrap">
                    <Badge :variant="getStatusColor(game.status)">
                      {{ game.status }}
                    </Badge>
                    <Badge
                      v-if="game.is_draw"
                      variant="secondary"
                      class="bg-gray-500/10 text-gray-600 hover:bg-gray-500/20 border-gray-200"
                    >
                      Draw
                    </Badge>
                    <Badge
                      v-else-if="isCapote(game)"
                      variant="secondary"
                      class="bg-yellow-500/10 text-yellow-600 hover:bg-yellow-500/20 border-yellow-200"
                    >
                      Capote
                    </Badge>
                    <Badge
                      v-else-if="isBandeira(game)"
                      variant="secondary"
                      class="bg-amber-500/10 text-amber-600 hover:bg-amber-500/20 border-amber-200"
                    >
                      Bandeira
                    </Badge>
                    <Badge v-if="isForfeit(game)" variant="destructive" class="gap-1 pl-1">
                      <HandMetal class="w-3 h-3" />
                      Forfeit
                    </Badge>
                  </div>
                </TableCell>
                <TableCell class="text-right text-xs text-muted-foreground">
                  {{ formatDuration(game.total_time) }}
                </TableCell>
              </TableRow>
            </TableBody>
          </Table>
        </div>

        <!-- Pagination -->
        <div class="flex items-center justify-between px-2">
          <div class="text-xs text-muted-foreground">Total {{ gamesTotal }} games</div>
          <div v-if="gamesTotalPages > 1" class="flex items-center gap-2">
            <Button
              variant="outline"
              size="icon"
              class="h-8 w-8"
              :disabled="gamesPage <= 1"
              @click="fetchGames(gamesPage - 1)"
            >
              <ChevronLeft class="w-4 h-4" />
            </Button>
            <div class="text-sm font-medium min-w-[3rem] text-center">
              {{ gamesPage }} / {{ gamesTotalPages }}
            </div>
            <Button
              variant="outline"
              size="icon"
              class="h-8 w-8"
              :disabled="gamesPage >= gamesTotalPages"
              @click="fetchGames(gamesPage + 1)"
            >
              <ChevronRight class="w-4 h-4" />
            </Button>
          </div>
        </div>
      </div>

      <!-- Matches View -->
      <div v-else-if="activeTab === 'matches'" class="space-y-4">
        <div class="rounded-md border bg-card">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead class="w-[180px]">Date</TableHead>
                <TableHead>Players</TableHead>
                <TableHead>Type</TableHead>
                <TableHead>Score (Marks)</TableHead>
                <TableHead>Winner</TableHead>
                <TableHead>Status</TableHead>
                <TableHead class="text-right">Duration</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-if="loading">
                <TableCell colspan="7" class="h-24 text-center">
                  <div class="flex justify-center items-center gap-2 text-muted-foreground">
                    Loading data...
                  </div>
                </TableCell>
              </TableRow>
              <TableRow v-else-if="matches.length === 0">
                <TableCell colspan="7" class="h-24 text-center text-muted-foreground">
                  No matches found.
                </TableCell>
              </TableRow>
              <TableRow v-else v-for="match in matches" :key="match.id">
                <TableCell class="font-medium text-xs text-muted-foreground">
                  <div>{{ formatDate(match.ended_at || match.began_at).split(',')[0] }}</div>
                  <div class="opacity-70">
                    {{ formatDate(match.ended_at || match.began_at).split(',')[1] }}
                  </div>
                </TableCell>
                <TableCell>
                  <div class="flex flex-col gap-0.5 text-sm">
                    <span :class="{ 'font-semibold': match.winner_user_id === match.player1?.id }">
                      {{ match.player1?.nickname || 'Player 1' }}
                    </span>
                    <span :class="{ 'font-semibold': match.winner_user_id === match.player2?.id }">
                      {{ match.player2?.nickname || 'Player 2' }}
                    </span>
                  </div>
                </TableCell>
                <TableCell>
                  <div class="flex items-center gap-2">
                    <Badge variant="outline" class="font-normal">
                      Bisca {{ match.type === '9' ? '9' : '3' }}
                    </Badge>
                    <Badge
                      variant="secondary"
                      class="font-normal text-xs px-1.5 h-5 bg-primary/10 text-primary border-primary/20"
                    >
                      {{ match.stake }} coins
                    </Badge>
                  </div>
                </TableCell>
                <TableCell>
                  <div class="flex flex-col gap-0.5 text-sm">
                    <span>{{ match.player1_marks || 0 }} marks</span>
                    <span>{{ match.player2_marks || 0 }} marks</span>
                  </div>
                </TableCell>
                <TableCell>
                  <div class="flex items-center gap-2">
                    <Trophy v-if="match.winner_user_id" class="w-3.5 h-3.5 text-amber-500" />
                    <span class="text-sm font-medium">
                      {{
                        match.winner_user_id
                          ? match.winner_user_id === match.player1?.id
                            ? match.player1?.nickname
                            : match.player2?.nickname
                          : '-'
                      }}
                    </span>
                  </div>
                </TableCell>
                <TableCell>
                  <div class="flex gap-1.5 flex-wrap">
                    <Badge :variant="getStatusColor(match.status)">
                      {{ match.status }}
                    </Badge>
                    <Badge v-if="isForfeit(match)" variant="destructive" class="gap-1 pl-1">
                      <HandMetal class="w-3 h-3" />
                      Forfeit
                    </Badge>
                  </div>
                </TableCell>
                <TableCell class="text-right text-xs text-muted-foreground">
                  {{ formatDuration(match.total_time) }}
                </TableCell>
              </TableRow>
            </TableBody>
          </Table>
        </div>

        <!-- Pagination -->
        <div class="flex items-center justify-between px-2">
          <div class="text-xs text-muted-foreground">Total {{ matchesTotal }} matches</div>
          <div v-if="matchesTotalPages > 1" class="flex items-center gap-2">
            <Button
              variant="outline"
              size="icon"
              class="h-8 w-8"
              :disabled="matchesPage <= 1"
              @click="fetchMatches(matchesPage - 1)"
            >
              <ChevronLeft class="w-4 h-4" />
            </Button>
            <div class="text-sm font-medium min-w-[3rem] text-center">
              {{ matchesPage }} / {{ matchesTotalPages }}
            </div>
            <Button
              variant="outline"
              size="icon"
              class="h-8 w-8"
              :disabled="matchesPage >= matchesTotalPages"
              @click="fetchMatches(matchesPage + 1)"
            >
              <ChevronRight class="w-4 h-4" />
            </Button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
