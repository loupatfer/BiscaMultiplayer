<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { useAPIStore } from '@/stores/api'
import { useAuthStore } from '@/stores/auth'
import { Trophy, Target, Medal, Gamepad2, ArrowLeft, Crown, User } from 'lucide-vue-next'

const props = defineProps({
  class: { type: null, required: false },
})

const router = useRouter()
const apiStore = useAPIStore()
const authStore = useAuthStore()

const loading = ref(true)
const activeTab = ref('games') // 'games' or 'matches'
const leaderboard = ref([])
const playerStats = ref(null)

const isAuthenticated = computed(() => !!authStore.currentUser)

const fetchLeaderboard = async () => {
  loading.value = true
  try {
    const response = await apiStore.getGlobalLeaderboard(activeTab.value)
    leaderboard.value = response.data.leaderboard || []
  } catch (err) {
    console.error('Failed to fetch leaderboard:', err)
    leaderboard.value = []
  } finally {
    loading.value = false
  }
}

const fetchPlayerStats = async () => {
  if (!isAuthenticated.value) return
  try {
    const response = await apiStore.getPlayerStats()
    playerStats.value = response.data
  } catch (err) {
    console.error('Failed to fetch player stats:', err)
  }
}

const switchTab = (tab) => {
  activeTab.value = tab
  fetchLeaderboard()
}

const getRankIcon = (rank) => {
  if (rank === 1) return { icon: Crown, color: 'text-yellow-500' }
  if (rank === 2) return { icon: Medal, color: 'text-gray-400' }
  if (rank === 3) return { icon: Medal, color: 'text-amber-600' }
  return { icon: User, color: 'text-muted-foreground' }
}

const getRankBg = (rank) => {
  if (rank === 1) return 'bg-yellow-500/10 border-yellow-500/30'
  if (rank === 2) return 'bg-gray-400/10 border-gray-400/30'
  if (rank === 3) return 'bg-amber-600/10 border-amber-600/30'
  return 'bg-muted/50'
}

onMounted(() => {
  fetchLeaderboard()
  fetchPlayerStats()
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
          <h1 class="text-2xl font-bold">Leaderboards</h1>
          <p class="text-muted-foreground text-sm">Top multiplayer players</p>
        </div>
      </div>

      <!-- Personal Stats Card (if authenticated) -->
      <Card v-if="playerStats" class="mb-8 border-primary/20">
        <CardHeader class="pb-3">
          <CardTitle class="text-lg flex items-center gap-2">
            <Trophy class="w-5 h-5 text-primary" />
            Your Stats
          </CardTitle>
        </CardHeader>
        <CardContent>
          <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
            <div class="text-center p-3 bg-muted rounded-lg">
              <p class="text-2xl font-bold text-primary">{{ playerStats.games?.wins || 0 }}</p>
              <p class="text-xs text-muted-foreground">Game Wins</p>
            </div>
            <div class="text-center p-3 bg-muted rounded-lg">
              <p class="text-2xl font-bold text-primary">{{ playerStats.matches?.wins || 0 }}</p>
              <p class="text-xs text-muted-foreground">Match Wins</p>
            </div>
            <div class="text-center p-3 bg-muted rounded-lg">
              <p class="text-2xl font-bold text-gray-500">
                {{ playerStats.games?.draws || 0 }}
              </p>
              <p class="text-xs text-muted-foreground">Draws</p>
            </div>
            <div class="text-center p-3 bg-muted rounded-lg">
              <p class="text-2xl font-bold text-yellow-500">
                {{ playerStats.games?.capotes || 0 }}
              </p>
              <p class="text-xs text-muted-foreground">Capotes</p>
            </div>
            <div class="text-center p-3 bg-muted rounded-lg">
              <p class="text-2xl font-bold text-amber-500">
                {{ playerStats.games?.bandeiras || 0 }}
              </p>
              <p class="text-xs text-muted-foreground">Bandeiras</p>
            </div>
          </div>
        </CardContent>
      </Card>

      <!-- Tabs -->
      <div class="flex gap-2 mb-6">
        <Button
          :variant="activeTab === 'games' ? 'default' : 'outline'"
          class="gap-2"
          @click="switchTab('games')"
        >
          <Gamepad2 class="w-4 h-4" />
          Game Wins
        </Button>
        <Button
          :variant="activeTab === 'matches' ? 'default' : 'outline'"
          class="gap-2"
          @click="switchTab('matches')"
        >
          <Target class="w-4 h-4" />
          Match Wins
        </Button>
      </div>

      <!-- Loading -->
      <div v-if="loading" class="flex justify-center py-12">
        <div
          class="animate-spin w-8 h-8 border-2 border-primary border-t-transparent rounded-full"
        ></div>
      </div>

      <!-- Leaderboard -->
      <Card v-else>
        <CardContent class="p-0">
          <div v-if="leaderboard.length === 0" class="py-12 text-center text-muted-foreground">
            No rankings yet. Be the first to play!
          </div>
          <div v-else class="divide-y">
            <div
              v-for="player in leaderboard"
              :key="player.user_id"
              class="flex items-center gap-4 p-4 hover:bg-muted/30 transition-colors"
              :class="getRankBg(player.rank)"
            >
              <!-- Rank -->
              <div
                class="w-10 h-10 rounded-full flex items-center justify-center"
                :class="player.rank <= 3 ? 'bg-background' : ''"
              >
                <component
                  :is="getRankIcon(player.rank).icon"
                  class="w-5 h-5"
                  :class="getRankIcon(player.rank).color"
                  v-if="player.rank <= 3"
                />
                <span v-else class="font-bold text-muted-foreground">{{ player.rank }}</span>
              </div>

              <!-- Player -->
              <div class="flex-1">
                <p class="font-medium">{{ player.nickname }}</p>
              </div>

              <!-- Wins -->
              <div class="text-right">
                <p class="text-xl font-bold">{{ player.wins }}</p>
                <p class="text-xs text-muted-foreground">wins</p>
              </div>
            </div>
          </div>
        </CardContent>
      </Card>

      <!-- View History Link -->
      <div class="flex justify-center mt-8" v-if="isAuthenticated">
        <Button variant="outline" class="gap-2" @click="router.push('/history')">
          View Your Game History
        </Button>
      </div>
    </main>
  </div>
</template>
