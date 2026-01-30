<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import axios from 'axios'
import { useAPIStore } from '@/stores/api'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card'
import { useAuthStore } from '@/stores/auth'
import { useGameStore } from '@/stores/game'
import {
  Gamepad2,
  Zap,
  History,
  Users,
  Trophy,
  Swords,
  Coins,
  BarChart3,
  Activity,
  Target,
  Crown,
  Medal,
  Frown,
  Minus,
  ChevronRight,
} from 'lucide-vue-next'

const props = defineProps({
  class: { type: null, required: false },
})

const router = useRouter()
const authStore = useAuthStore()
const gameStore = useGameStore()
const apiStore = useAPIStore()

const startingGame = ref(false)
const platformStats = ref(null)
const startingMatch = ref(false)
const leaderboard = ref([])
const recentGames = ref([])
const loadingLeaderboard = ref(true)
const loadingHistory = ref(true)

const user = computed(() => authStore.currentUser)
const userNickname = computed(() => user.value?.nickname || user.value?.name || 'Player')

const startGame = async (type) => {
  if (startingGame.value) return
  startingGame.value = true
  try {
    await gameStore.createSinglePlayerGame(type)
    router.push(`/game/${gameStore.currentGame.id}`)
  } catch (err) {
    console.error('Failed to start game:', err)
    alert(err.response?.data?.message || 'Failed to start game')
  } finally {
    startingGame.value = false
  }
}

const startMatch = async (type) => {
  if (startingMatch.value) return
  startingMatch.value = true
  try {
    await gameStore.createAuthSinglePlayerMatch(type)
    router.push(`/match-practice/${gameStore.authMatch.id}`)
  } catch (err) {
    console.error('Failed to start match:', err)
    alert(err.response?.data?.message || 'Failed to start match')
  } finally {
    startingMatch.value = false
  }
}

const goToLobby = () => {
  router.push('/lobby')
}

onMounted(async () => {
  fetchLeaderboard()
  fetchRecentGames()
  try {
    const response = await apiStore.getPublicStatistics()
    platformStats.value = response.data
  } catch (error) {
    console.error('Error fetching platform stats:', error)
  }
})

const fetchLeaderboard = async () => {
  try {
    const response = await apiStore.getGlobalLeaderboard('games')
    leaderboard.value = (response.data.leaderboard || []).slice(0, 3)
  } catch (err) {
    console.error('Failed to fetch leaderboard:', err)
  } finally {
    loadingLeaderboard.value = false
  }
}

const fetchRecentGames = async () => {
  try {
    const response = await apiStore.getGameHistory(1)
    recentGames.value = (response.data.data || []).slice(0, 3)
  } catch (err) {
    console.error('Failed to fetch history:', err)
  } finally {
    loadingHistory.value = false
  }
}

const getRankIcon = (rank) => {
  if (rank === 1) return Crown
  return Medal
}

const getRankColor = (rank) => {
  if (rank === 1) return 'text-yellow-500'
  if (rank === 2) return 'text-gray-400'
  return 'text-amber-600'
}

const getOutcomeInfo = (game) => {
  if (game.is_draw) return { label: 'Draw', color: 'text-yellow-500', bg: 'bg-yellow-500/10' }
  if (game.winner_user_id === user.value?.id) {
    return { label: 'Win', color: 'text-green-500', bg: 'bg-green-500/10' }
  }
  return { label: 'Loss', color: 'text-red-500', bg: 'bg-red-500/10' }
}

const formatDate = (dateStr) => {
  if (!dateStr) return '-'
  const date = new Date(dateStr)
  return date.toLocaleDateString('pt-PT', { day: '2-digit', month: '2-digit' })
}

const getOpponent = (game) => {
  // Check if current user is player1 or player2 and return the other player
  if (game.player1_user_id === user.value?.id) {
    return game.player2?.nickname || game.player2?.name || 'Bot'
  } else {
    return game.player1?.nickname || game.player1?.name || 'Bot'
  }
}
</script>

<template>
  <div :class="cn('flex-1 bg-background', props.class)">
    <main>
      <section class="container px-4 py-12 md:py-16 mx-auto">
        <div class="flex flex-col items-center justify-center text-center space-y-4 mb-12">
          <h1 class="text-3xl font-bold tracking-tighter sm:text-4xl">
            Welcome back, <span class="text-primary">{{ userNickname }}</span
            >!
          </h1>
          <p class="max-w-150 text-muted-foreground md:text-lg">
            Ready to play some Bisca? Challenge other players online or practice against the bot.
          </p>
        </div>

        <div class="max-w-4xl mx-auto mb-12">
          <Card
            class="border-2 border-primary/20 shadow-xl bg-linear-to-br from-primary/5 to-primary/10"
          >
            <CardHeader class="pb-4">
              <div class="flex items-center justify-between">
                <div class="flex items-center gap-3">
                  <div
                    class="w-14 h-14 rounded-full bg-primary/20 flex items-center justify-center"
                  >
                    <Users class="w-7 h-7 text-primary" />
                  </div>
                  <div>
                    <CardTitle class="text-2xl">Play Online</CardTitle>
                    <CardDescription class="text-base"
                      >Challenge real players for coins!</CardDescription
                    >
                  </div>
                </div>
                <div
                  class="hidden sm:flex items-center gap-2 bg-yellow-500/10 px-4 py-2 rounded-full"
                >
                  <Coins class="h-5 w-5 text-yellow-500" />
                  <span class="text-sm font-medium">2 coins entry</span>
                </div>
              </div>
            </CardHeader>
            <CardContent class="space-y-4">
              <div class="grid sm:grid-cols-2 gap-4">
                <div class="flex items-center gap-3 p-3 bg-background/50 rounded-lg">
                  <Swords class="w-5 h-5 text-blue-500" />
                  <div>
                    <p class="font-medium text-sm">Standalone Games</p>
                    <p class="text-xs text-muted-foreground">
                      Win 3, 4, or 6 coins based on points
                    </p>
                  </div>
                </div>
                <div class="flex items-center gap-3 p-3 bg-background/50 rounded-lg">
                  <Trophy class="w-5 h-5 text-yellow-500" />
                  <div>
                    <p class="font-medium text-sm">Matches (0-100 stake)</p>
                    <p class="text-xs text-muted-foreground">First to 4 marks wins the pot!</p>
                  </div>
                </div>
              </div>
              <Button size="lg" class="w-full gap-2 text-lg h-12 cursor-pointer" @click="goToLobby">
                <Users class="w-5 h-5" />
                Enter Game Lobby
              </Button>
            </CardContent>
          </Card>
        </div>

        <!-- Summary Section: Leaderboard & Recent Games -->
        <div class="max-w-4xl mx-auto mb-12">
          <div class="grid md:grid-cols-2 gap-6">
            <!-- Top Players -->
            <Card class="border-none shadow-lg">
              <CardHeader class="pb-3">
                <div class="flex items-center justify-between">
                  <CardTitle class="text-lg flex items-center gap-2">
                    <Trophy class="w-5 h-5 text-yellow-500" />
                    Top Players
                  </CardTitle>
                  <Button
                    variant="ghost"
                    size="sm"
                    class="gap-1 text-xs"
                    @click="router.push('/leaderboards')"
                  >
                    View All
                    <ChevronRight class="w-3 h-3" />
                  </Button>
                </div>
              </CardHeader>
              <CardContent>
                <div v-if="loadingLeaderboard" class="flex justify-center py-4">
                  <div
                    class="animate-spin w-5 h-5 border-2 border-primary border-t-transparent rounded-full"
                  ></div>
                </div>
                <div
                  v-else-if="leaderboard.length === 0"
                  class="text-center text-muted-foreground text-sm py-4"
                >
                  No rankings yet
                </div>
                <div v-else class="space-y-2">
                  <div
                    v-for="player in leaderboard"
                    :key="player.user_id"
                    class="flex items-center gap-3 p-2 rounded-lg bg-muted/50"
                  >
                    <component
                      :is="getRankIcon(player.rank)"
                      class="w-4 h-4"
                      :class="getRankColor(player.rank)"
                    />
                    <span class="flex-1 font-medium text-sm">{{ player.nickname }}</span>
                    <span class="text-sm text-muted-foreground">{{ player.wins }} wins</span>
                  </div>
                </div>
              </CardContent>
            </Card>

            <!-- Recent Games -->
            <Card class="border-none shadow-lg">
              <CardHeader class="pb-3">
                <div class="flex items-center justify-between">
                  <CardTitle class="text-lg flex items-center gap-2">
                    <History class="w-5 h-5 text-primary" />
                    Recent Games
                  </CardTitle>
                  <Button
                    variant="ghost"
                    size="sm"
                    class="gap-1 text-xs"
                    @click="router.push('/history')"
                  >
                    View All
                    <ChevronRight class="w-3 h-3" />
                  </Button>
                </div>
              </CardHeader>
              <CardContent>
                <div v-if="loadingHistory" class="flex justify-center py-4">
                  <div
                    class="animate-spin w-5 h-5 border-2 border-primary border-t-transparent rounded-full"
                  ></div>
                </div>
                <div
                  v-else-if="recentGames.length === 0"
                  class="text-center text-muted-foreground text-sm py-4"
                >
                  No games yet
                </div>
                <div v-else class="space-y-2">
                  <div
                    v-for="game in recentGames"
                    :key="game.id"
                    class="flex items-center gap-3 p-2 rounded-lg"
                    :class="getOutcomeInfo(game).bg"
                  >
                    <span
                      class="text-xs font-medium px-2 py-0.5 rounded"
                      :class="getOutcomeInfo(game).color"
                    >
                      {{ getOutcomeInfo(game).label }}
                    </span>
                    <span class="flex-1 text-sm">vs {{ getOpponent(game) }}</span>
                    <span class="text-xs text-muted-foreground">{{
                      formatDate(game.ended_at)
                    }}</span>
                  </div>
                </div>
              </CardContent>
            </Card>
          </div>
        </div>

        <div class="max-w-4xl mx-auto">
          <h2 class="text-xl font-semibold mb-4 text-center text-muted-foreground">
            Practice Mode
          </h2>

          <!-- Single Games -->
          <h3 class="text-md font-medium mb-3 text-muted-foreground flex items-center gap-2">
            <Gamepad2 class="w-4 h-4" />
            Single Games vs Bot
          </h3>
          <div class="grid md:grid-cols-2 gap-6 mb-8">
            <Card class="border-none shadow-lg hover:shadow-xl transition-shadow">
              <CardHeader>
                <div class="flex items-center gap-3">
                  <div
                    class="w-12 h-12 rounded-full bg-primary/10 flex items-center justify-center"
                  >
                    <Zap class="w-6 h-6 text-primary" />
                  </div>
                  <div>
                    <CardTitle>Bisca de 3</CardTitle>
                    <CardDescription>Quick game with 3-card hands</CardDescription>
                  </div>
                </div>
              </CardHeader>
              <CardContent class="space-y-4">
                <p class="text-sm text-muted-foreground">Free practice - no coins required</p>
                <Button
                  variant="outline"
                  class="w-full gap-2 cursor-pointer"
                  @click="startGame('3')"
                  :disabled="startingGame"
                >
                  <Gamepad2 class="w-4 h-4" />
                  {{ startingGame ? 'Starting...' : 'Play vs Bot' }}
                </Button>
              </CardContent>
            </Card>

            <Card class="border-none shadow-lg hover:shadow-xl transition-shadow">
              <CardHeader>
                <div class="flex items-center gap-3">
                  <div
                    class="w-12 h-12 rounded-full bg-primary/10 flex items-center justify-center"
                  >
                    <Gamepad2 class="w-6 h-6 text-primary" />
                  </div>
                  <div>
                    <CardTitle>Bisca de 9</CardTitle>
                    <CardDescription>Classic game with 9-card hands</CardDescription>
                  </div>
                </div>
              </CardHeader>
              <CardContent class="space-y-4">
                <p class="text-sm text-muted-foreground">Free practice - no coins required</p>
                <Button
                  variant="outline"
                  class="w-full gap-2 cursor-pointer"
                  @click="startGame('9')"
                  :disabled="startingGame"
                >
                  <Gamepad2 class="w-4 h-4" />
                  {{ startingGame ? 'Starting...' : 'Play vs Bot' }}
                </Button>
              </CardContent>
            </Card>
          </div>

          <!-- Match Practice -->
          <h3 class="text-md font-medium mb-3 text-muted-foreground flex items-center gap-2">
            <Target class="w-4 h-4" />
            Match Practice vs Bot (First to 4 wins)
          </h3>
          <div class="grid md:grid-cols-2 gap-6">
            <Card class="border-none shadow-lg hover:shadow-xl transition-shadow">
              <CardHeader>
                <div class="flex items-center gap-3">
                  <div
                    class="w-12 h-12 rounded-full bg-yellow-500/10 flex items-center justify-center"
                  >
                    <Trophy class="w-6 h-6 text-yellow-500" />
                  </div>
                  <div>
                    <CardTitle>Match Bisca de 3</CardTitle>
                    <CardDescription>First to 4 marks wins the match</CardDescription>
                  </div>
                </div>
              </CardHeader>
              <CardContent class="space-y-4">
                <p class="text-sm text-muted-foreground">
                  Practice match format - no coins required
                </p>
                <Button
                  variant="outline"
                  class="w-full gap-2 cursor-pointer"
                  @click="startMatch('3')"
                  :disabled="startingMatch"
                >
                  <Trophy class="w-4 h-4" />
                  {{ startingMatch ? 'Starting...' : 'Play Match vs Bot' }}
                </Button>
              </CardContent>
            </Card>

            <Card class="border-none shadow-lg hover:shadow-xl transition-shadow">
              <CardHeader>
                <div class="flex items-center gap-3">
                  <div
                    class="w-12 h-12 rounded-full bg-yellow-500/10 flex items-center justify-center"
                  >
                    <Trophy class="w-6 h-6 text-yellow-500" />
                  </div>
                  <div>
                    <CardTitle>Match Bisca de 9</CardTitle>
                    <CardDescription>First to 4 marks wins the match</CardDescription>
                  </div>
                </div>
              </CardHeader>
              <CardContent class="space-y-4">
                <p class="text-sm text-muted-foreground">
                  Practice match format - no coins required
                </p>
                <Button
                  variant="outline"
                  class="w-full gap-2 cursor-pointer"
                  @click="startMatch('9')"
                  :disabled="startingMatch"
                >
                  <Trophy class="w-4 h-4" />
                  {{ startingMatch ? 'Starting...' : 'Play Match vs Bot' }}
                </Button>
              </CardContent>
            </Card>
          </div>
        </div>
        <br />
        <div v-if="platformStats" class="max-w-4xl mx-auto mb-8">
          <h2
            class="text-xl font-semibold mb-4 text-center text-muted-foreground flex items-center justify-center gap-2"
          >
            <BarChart3 class="w-5 h-5" /> Community Stats
          </h2>
          <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <Card class="bg-muted/30 border-dashed">
              <CardContent class="p-6 flex flex-col items-center justify-center text-center">
                <Users class="w-6 h-6 text-blue-500 mb-2" />
                <span class="text-2xl font-bold">{{ platformStats.total_players }}</span>
                <span class="text-xs text-muted-foreground uppercase font-semibold"
                  >Total Players</span
                >
              </CardContent>
            </Card>
            <Card class="bg-muted/30 border-dashed">
              <CardContent class="p-6 flex flex-col items-center justify-center text-center">
                <Gamepad2 class="w-6 h-6 text-green-500 mb-2" />
                <span class="text-2xl font-bold">{{ platformStats.total_games }}</span>
                <span class="text-xs text-muted-foreground uppercase font-semibold"
                  >Games Played</span
                >
              </CardContent>
            </Card>
            <Card class="bg-muted/30 border-dashed col-span-2 md:col-span-1">
              <CardContent class="p-6 flex flex-col items-center justify-center text-center">
                <Activity class="w-6 h-6 text-orange-500 mb-2" />
                <span class="text-2xl font-bold">{{ platformStats.online_players ?? 0 }}</span>
                <span class="text-xs text-muted-foreground uppercase font-semibold"
                  >Online Now</span
                >
              </CardContent>
            </Card>
          </div>
        </div>

        <div class="flex justify-center gap-4 mt-8">
          <Button variant="outline" class="gap-2 cursor-pointer" @click="router.push('/history')">
            <History class="w-4 h-4" />
            Game History
          </Button>
          <Button
            variant="outline"
            class="gap-2 cursor-pointer"
            @click="router.push('/leaderboards')"
          >
            <Trophy class="w-4 h-4" />
            Leaderboards
          </Button>
          <Button
            variant="outline"
            class="gap-2 cursor-pointer"
            @click="router.push('/transactions')"
          >
            <Coins class="w-4 h-4" />
            Transactions
          </Button>
        </div>
      </section>
    </main>
  </div>
</template>
