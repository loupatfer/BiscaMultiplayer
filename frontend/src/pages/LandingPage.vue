<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import axios from 'axios'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import playingCards from '@/images/playingCards.png'
import {
  Trophy,
  Users,
  Globe,
  Play,
  LogIn,
  UserPlus,
  Bot,
  Gamepad2,
  Swords,
  Crown,
  Medal,
  ChevronRight,
  Activity,
} from 'lucide-vue-next'
import { useGameStore } from '@/stores/game'
import { useAPIStore } from '@/stores/api'

const props = defineProps({
  class: { type: null, required: false },
})

const router = useRouter()
const gameStore = useGameStore()
const apiStore = useAPIStore()

const showPlayDialog = ref(false)
const selectedGameType = ref(null)
const isCreatingGame = ref(false)
const leaderboard = ref([])
const loadingLeaderboard = ref(true)
const platformStats = ref(null)

const features = [
  {
    title: 'Multiplayer',
    description: 'Challenge friends or play against random opponents in real-time.',
    icon: Users,
  },
  {
    title: 'Ranked Matches',
    description: 'Climb the leaderboard and become the Bisca champion.',
    icon: Trophy,
  },
  {
    title: 'Play Anywhere',
    description: 'Seamless experience across desktop and mobile devices.',
    icon: Globe,
  },
]

const openPlayDialog = () => {
  showPlayDialog.value = true
}

const startGuestGame = async (type) => {
  isCreatingGame.value = true
  try {
    await gameStore.createGuestGame(type)
    showPlayDialog.value = false
    router.push(`/play/${gameStore.guestGame.id}`)
  } catch (err) {
    console.error('Failed to create guest game:', err)
  } finally {
    isCreatingGame.value = false
  }
}

const startGuestMatch = async (type) => {
  isCreatingGame.value = true
  try {
    await gameStore.createGuestMatch(type)
    showPlayDialog.value = false
    router.push(`/play-match/${gameStore.guestMatch.id}`)
  } catch (err) {
    console.error('Failed to create guest match:', err)
  } finally {
    isCreatingGame.value = false
  }
}

const fetchLeaderboard = async () => {
  try {
    const response = await apiStore.getGlobalLeaderboard('games')
    leaderboard.value = (response.data.leaderboard || []).slice(0, 5)
  } catch (err) {
    console.error('Failed to fetch leaderboard:', err)
  } finally {
    loadingLeaderboard.value = false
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

onMounted(async () => {
  fetchLeaderboard()
  // Fetch platform stats including online players (from Redis db0)
  try {
    const response = await apiStore.getPublicStatistics()
    platformStats.value = response.data
  } catch (error) {
    console.error('Error fetching platform stats:', error)
  }
})
</script>

<template>
  <div :class="cn('min-h-screen flex flex-col bg-background', props.class)">
    <header
      class="border-b sticky top-0 z-50 bg-background/95 backdrop-blur supports-[backdrop-filter]:bg-background/60"
    >
      <div class="container flex h-16 items-center justify-between px-4 md:px-6">
        <div class="flex items-center gap-2 font-bold text-xl tracking-tighter">Bisca</div>
        <nav class="flex items-center gap-4">
          <Button variant="ghost" @click="router.push('/login')" class="gap-2">
            <LogIn class="w-4 h-4" />
            Log in
          </Button>
          <Button @click="router.push('/register')" class="gap-2">
            <UserPlus class="w-4 h-4" />
            Register
          </Button>
        </nav>
      </div>
    </header>

    <main class="flex-1">
      <section class="container px-4 py-12 md:py-24 lg:py-32">
        <div class="grid gap-12 lg:grid-cols-2 lg:gap-8 items-center">
          <div class="flex flex-col justify-center space-y-8 text-center lg:text-left">
            <div class="space-y-4">
              <h1 class="text-4xl font-extrabold tracking-tighter sm:text-5xl xl:text-6xl/none">
                The Game of <span class="text-primary">Bisca</span>
              </h1>
              <p class="max-w-[600px] text-muted-foreground md:text-xl mx-auto lg:mx-0">
                Experience the traditional Portuguese card game like never before. Bluff, count
                points, and win trumps in a modern, sleek interface.
              </p>
            </div>
            <div class="flex flex-col gap-4 min-[400px]:flex-row justify-center lg:justify-start">
              <Button
                size="lg"
                class="px-8 gap-2 shadow-lg hover:shadow-xl transition-all"
                @click="openPlayDialog"
              >
                <Gamepad2 class="w-5 h-5" />
                Try Now - Free
              </Button>
              <Button variant="outline" size="lg" class="gap-2" @click="router.push('/register')">
                <UserPlus class="w-5 h-5" />
                Create Account
              </Button>
            </div>
            <p class="text-sm text-muted-foreground">
              Play instantly against the bot, no registration required!
            </p>
          </div>

          <div
            class="mx-auto lg:mr-0 relative w-full max-w-[500px] aspect-square lg:aspect-video overflow-hidden rounded-xl shadow-2xl ring-1 ring-gray-900/10 dark:ring-gray-50/10 group"
          >
            <img
              :src="playingCards"
              alt="Bisca Game Table"
              class="absolute inset-0 h-full w-full object-cover dark:brightness-[0.8] transition-transform duration-700 group-hover:scale-105"
            />
            <div class="absolute inset-0 bg-linear-to-tr from-background/40 to-transparent"></div>
          </div>
        </div>

        <!-- Live Stats Bar -->
        <div
          v-if="platformStats"
          class="flex flex-wrap justify-center gap-6 mt-8 p-4 bg-muted/50 rounded-xl"
        >
          <div class="flex items-center gap-2">
            <Activity class="w-5 h-5 text-green-500" />
            <span class="font-bold">{{ platformStats.online_players ?? 0 }}</span>
            <span class="text-muted-foreground text-sm">Online Now</span>
          </div>
          <div class="flex items-center gap-2">
            <Users class="w-5 h-5 text-blue-500" />
            <span class="font-bold">{{ platformStats.total_players ?? 0 }}</span>
            <span class="text-muted-foreground text-sm">Total Players</span>
          </div>
          <div class="flex items-center gap-2">
            <Gamepad2 class="w-5 h-5 text-primary" />
            <span class="font-bold">{{ platformStats.total_games ?? 0 }}</span>
            <span class="text-muted-foreground text-sm">Games Played</span>
          </div>
        </div>
      </section>

      <section class="w-full py-8 md:py-12 bg-muted/50">
        <div class="container px-4 md:px-6">
          <div class="grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
            <Card
              v-for="(feature, index) in features"
              :key="index"
              class="bg-card border-none shadow-sm hover:shadow-lg transition-all duration-300 hover:-translate-y-1"
            >
              <CardHeader>
                <div
                  class="w-12 h-12 rounded-full bg-primary/10 flex items-center justify-center mb-3"
                >
                  <component :is="feature.icon" class="h-6 w-6 text-primary" v-if="feature.icon" />
                </div>
                <CardTitle>{{ feature.title }}</CardTitle>
              </CardHeader>
              <CardContent>
                <CardDescription class="text-base">
                  {{ feature.description }}
                </CardDescription>
              </CardContent>
            </Card>
          </div>
        </div>
      </section>

      <!-- Leaderboard & Play Section -->
      <section class="w-full py-16 md:py-24 border-t">
        <div class="container px-4 md:px-6">
          <div class="grid lg:grid-cols-2 gap-8 max-w-5xl mx-auto">
            <!-- Leaderboard -->
            <Card class="border-none shadow-lg">
              <CardHeader class="pb-4">
                <div class="flex items-center gap-3">
                  <div
                    class="w-12 h-12 rounded-full bg-yellow-500/10 flex items-center justify-center"
                  >
                    <Trophy class="w-6 h-6 text-yellow-500" />
                  </div>
                  <div>
                    <CardTitle class="text-xl">Top Players</CardTitle>
                    <CardDescription>Compete for a spot on the leaderboard</CardDescription>
                  </div>
                </div>
              </CardHeader>
              <CardContent>
                <div v-if="loadingLeaderboard" class="flex justify-center py-6">
                  <div
                    class="animate-spin w-6 h-6 border-2 border-primary border-t-transparent rounded-full"
                  ></div>
                </div>
                <div
                  v-else-if="leaderboard.length === 0"
                  class="text-center text-muted-foreground py-6"
                >
                  No rankings yet. Be the first!
                </div>
                <div v-else class="space-y-2">
                  <div
                    v-for="player in leaderboard"
                    :key="player.user_id"
                    class="flex items-center gap-3 p-2.5 rounded-lg bg-muted/50"
                  >
                    <div
                      class="w-7 h-7 rounded-full bg-background flex items-center justify-center"
                    >
                      <component
                        :is="getRankIcon(player.rank)"
                        class="w-4 h-4"
                        :class="getRankColor(player.rank)"
                        v-if="player.rank <= 3"
                      />
                      <span v-else class="text-xs font-bold text-muted-foreground">{{
                        player.rank
                      }}</span>
                    </div>
                    <span class="flex-1 font-medium text-sm">{{ player.nickname }}</span>
                    <span class="text-sm text-muted-foreground">{{ player.wins }} wins</span>
                  </div>
                </div>
                <Button
                  variant="ghost"
                  class="w-full mt-4 gap-2"
                  @click="router.push('/leaderboards')"
                >
                  View Full Leaderboard
                  <ChevronRight class="w-4 h-4" />
                </Button>
              </CardContent>
            </Card>

            <!-- Try Now -->
            <Card class="border-none shadow-lg bg-gradient-to-br from-primary/5 to-primary/10">
              <CardHeader class="pb-4">
                <div class="flex items-center gap-3">
                  <div
                    class="w-12 h-12 rounded-full bg-primary/20 flex items-center justify-center"
                  >
                    <Gamepad2 class="w-6 h-6 text-primary" />
                  </div>
                  <div>
                    <CardTitle class="text-xl">Play Now</CardTitle>
                    <CardDescription>No registration required</CardDescription>
                  </div>
                </div>
              </CardHeader>
              <CardContent class="space-y-4">
                <p class="text-sm text-muted-foreground">
                  Try Bisca against our bot - completely free!
                </p>
                <div class="grid grid-cols-2 gap-3">
                  <Button
                    size="lg"
                    class="h-14 flex-col gap-1"
                    @click="startGuestGame('3')"
                    :disabled="isCreatingGame"
                  >
                    <span class="font-bold">Bisca de 3</span>
                    <span class="text-xs opacity-70">Quick Game</span>
                  </Button>
                  <Button
                    size="lg"
                    class="h-14 flex-col gap-1"
                    @click="startGuestGame('9')"
                    :disabled="isCreatingGame"
                  >
                    <span class="font-bold">Bisca de 9</span>
                    <span class="text-xs opacity-70">Classic</span>
                  </Button>
                </div>
                <div class="pt-2">
                  <p class="text-xs text-center text-muted-foreground mb-3">
                    Or play a full match (first to 4 wins)
                  </p>
                  <div class="grid grid-cols-2 gap-3">
                    <Button
                      variant="secondary"
                      class="gap-1"
                      @click="startGuestMatch('3')"
                      :disabled="isCreatingGame"
                    >
                      <Swords class="w-4 h-4" />
                      Match 3
                    </Button>
                    <Button
                      variant="secondary"
                      class="gap-1"
                      @click="startGuestMatch('9')"
                      :disabled="isCreatingGame"
                    >
                      <Swords class="w-4 h-4" />
                      Match 9
                    </Button>
                  </div>
                </div>
                <div class="pt-4 text-center border-t">
                  <p class="text-sm text-muted-foreground">
                    Want multiplayer?
                    <a href="/register" class="text-primary hover:underline font-medium"
                      >Create account</a
                    >
                  </p>
                </div>
              </CardContent>
            </Card>
          </div>
        </div>
      </section>
    </main>

    <!-- Play Dialog -->
    <Dialog v-model:open="showPlayDialog">
      <DialogContent class="sm:max-w-md">
        <DialogHeader>
          <DialogTitle class="flex items-center gap-2">
            <Gamepad2 class="w-5 h-5" />
            Choose Game Mode
          </DialogTitle>
          <DialogDescription>
            Play a single game or a full match (first to 4 wins) against the bot.
          </DialogDescription>
        </DialogHeader>
        <div class="grid gap-4 py-4">
          <!-- Single Game Options -->
          <div class="space-y-2">
            <p class="text-sm font-medium text-muted-foreground">Single Game</p>
            <div class="grid grid-cols-2 gap-2">
              <Button
                size="lg"
                variant="outline"
                class="h-16 flex flex-col gap-1"
                @click="startGuestGame('3')"
                :disabled="isCreatingGame"
              >
                <span class="font-bold">Bisca de 3</span>
                <span class="text-xs opacity-70">Quick</span>
              </Button>
              <Button
                size="lg"
                variant="outline"
                class="h-16 flex flex-col gap-1"
                @click="startGuestGame('9')"
                :disabled="isCreatingGame"
              >
                <span class="font-bold">Bisca de 9</span>
                <span class="text-xs opacity-70">Classic</span>
              </Button>
            </div>
          </div>

          <!-- Match Options -->
          <div class="space-y-2">
            <p class="text-sm font-medium text-muted-foreground">Match (First to 4 Wins)</p>
            <div class="grid grid-cols-2 gap-2">
              <Button
                size="lg"
                class="h-16 flex flex-col gap-1"
                @click="startGuestMatch('3')"
                :disabled="isCreatingGame"
              >
                <span class="font-bold">Bisca de 3</span>
                <span class="text-xs opacity-70">Quick Match</span>
              </Button>
              <Button
                size="lg"
                class="h-16 flex flex-col gap-1"
                @click="startGuestMatch('9')"
                :disabled="isCreatingGame"
              >
                <span class="font-bold">Bisca de 9</span>
                <span class="text-xs opacity-70">Classic Match</span>
              </Button>
            </div>
          </div>
        </div>
        <div class="text-center text-sm text-muted-foreground">
          <p>
            Want to play against other players?
            <a href="/register" class="text-primary hover:underline">Sign up</a> for free!
          </p>
        </div>
      </DialogContent>
    </Dialog>
  </div>
</template>
