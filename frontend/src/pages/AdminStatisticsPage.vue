<script setup>
import { ref, onMounted, computed } from 'vue'
import { useAPIStore } from '@/stores/api'
import {
  BarChart3,
  Users,
  Gamepad2,
  Coins,
  Loader2,
  Activity,
  Trophy,
  TrendingUp,
  Clock,
  Swords,
  Crown,
  CreditCard,
  CalendarDays,
  Zap,
} from 'lucide-vue-next'
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'

import BarChart from '@/components/charts/BarChart.vue'
import LineChart from '@/components/charts/LineChart.vue'
import PieChart from '@/components/charts/PieChart.vue'

const apiStore = useAPIStore()
const isLoading = ref(true)
const stats = ref({})
const currentTab = ref('overview')

const chartColors = {
  blue: 'rgba(59, 130, 246, 0.8)',
  green: 'rgba(34, 197, 94, 0.8)',
  purple: 'rgba(168, 85, 247, 0.8)',
  orange: 'rgba(249, 115, 22, 0.8)',
  pink: 'rgba(236, 72, 153, 0.8)',
  cyan: 'rgba(6, 182, 212, 0.8)',
  yellow: 'rgba(234, 179, 8, 0.8)',
  red: 'rgba(239, 68, 68, 0.8)',
}

// Charts data
const activityChartData = computed(() => {
  const gamesData = stats.value.charts?.games_per_day || []
  const matchesData = stats.value.charts?.matches_per_day || []

  const allDates = [
    ...new Set([...gamesData.map((d) => d.date), ...matchesData.map((d) => d.date)]),
  ].sort()

  const gamesMap = Object.fromEntries(gamesData.map((d) => [d.date, d.total]))
  const matchesMap = Object.fromEntries(matchesData.map((d) => [d.date, d.total]))

  return {
    labels: allDates.map((d) => formatDate(d)),
    datasets: [
      {
        label: 'Games',
        data: allDates.map((d) => gamesMap[d] || 0),
        borderColor: chartColors.blue,
        backgroundColor: 'rgba(59, 130, 246, 0.1)',
        fill: true,
      },
      {
        label: 'Matches',
        data: allDates.map((d) => matchesMap[d] || 0),
        borderColor: chartColors.purple,
        backgroundColor: 'rgba(168, 85, 247, 0.1)',
        fill: true,
      },
    ],
  }
})

const playersChartData = computed(() => {
  const data = stats.value.charts?.players_per_day || []
  return {
    labels: data.map((d) => formatDate(d.date)),
    datasets: [
      {
        label: 'New Players',
        data: data.map((d) => d.total),
        borderColor: chartColors.green,
        backgroundColor: 'rgba(34, 197, 94, 0.1)',
        fill: true,
      },
    ],
  }
})

const revenueChartData = computed(() => {
  const data = stats.value.charts?.revenue_per_month || []
  return {
    labels: data.map((d) => formatMonth(d.month)),
    datasets: [
      {
        label: 'Revenue (€)',
        data: data.map((d) => parseFloat(d.total)),
        borderColor: chartColors.yellow,
        backgroundColor: 'rgba(234, 179, 8, 0.1)',
        fill: true,
      },
    ],
  }
})

const hourlyActivityData = computed(() => {
  const data = stats.value.charts?.activity_by_hour || []
  const hours = Array.from({ length: 24 }, (_, i) => i)
  const dataMap = Object.fromEntries(data.map((d) => [d.hour, d.total]))

  return {
    labels: hours.map((h) => `${h}:00`),
    datasets: [
      {
        label: 'Games',
        data: hours.map((h) => dataMap[h] || 0),
        backgroundColor: chartColors.cyan,
        borderRadius: 4,
      },
    ],
  }
})

const gamesByTypeData = computed(() => {
  const data = stats.value.breakdowns?.games_by_type || []
  return {
    labels: data.map((d) => `Bisca de ${d.type}`),
    datasets: [
      {
        data: data.map((d) => d.total),
        backgroundColor: [chartColors.blue, chartColors.purple],
      },
    ],
  }
})

const gamesByModeData = computed(() => {
  const data = stats.value.breakdowns?.games_by_mode || []
  return {
    labels: data.map((d) => d.mode),
    datasets: [
      {
        data: data.map((d) => d.total),
        backgroundColor: [chartColors.green, chartColors.orange],
      },
    ],
  }
})

const purchasesByMethodData = computed(() => {
  const data = stats.value.breakdowns?.purchases_by_method || []
  return {
    labels: data.map((d) => d.payment_type || 'Unknown'),
    datasets: [
      {
        data: data.map((d) => parseFloat(d.total_euros) || 0),
        backgroundColor: [
          chartColors.blue,
          chartColors.green,
          chartColors.purple,
          chartColors.orange,
          chartColors.pink,
        ],
      },
    ],
  }
})

const formatDate = (dateStr) => {
  if (!dateStr) return ''
  const date = new Date(dateStr)
  return date.toLocaleDateString('pt-PT', { day: '2-digit', month: '2-digit' })
}

const formatMonth = (monthStr) => {
  if (!monthStr) return ''
  const [year, month] = monthStr.split('-')
  const date = new Date(year, month - 1)
  return date.toLocaleDateString('pt-PT', { month: 'short', year: '2-digit' })
}

const formatDateTime = (dateStr) => {
  if (!dateStr) return '-'
  const date = new Date(dateStr)
  return date.toLocaleDateString('pt-PT', {
    day: '2-digit',
    month: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
  })
}

const formatCurrency = (value) => {
  return `€${parseFloat(value || 0).toFixed(2)}`
}

const winRate = (wins, total) => {
  if (!total) return '0%'
  return `${Math.round((wins / total) * 100)}%`
}

const fetchStats = async () => {
  try {
    isLoading.value = true
    const response = await apiStore.getAdminStatistics()
    if (response.data) {
      stats.value = response.data
    }
  } catch (e) {
    console.error('Error loading statistics:', e)
  } finally {
    isLoading.value = false
  }
}

onMounted(fetchStats)
</script>

<template>
  <div class="space-y-6">
    <div v-if="isLoading" class="flex justify-center p-12">
      <Loader2 class="h-8 w-8 animate-spin text-primary" />
    </div>

    <div v-else class="space-y-6">
      <!-- Header -->
      <div class="flex items-center justify-between">
        <div>
          <h1 class="text-2xl font-bold">Platform Statistics</h1>
          <p class="text-muted-foreground">Complete platform analytics and insights</p>
        </div>
        <div class="flex items-center gap-2 text-sm text-muted-foreground">
          <Activity class="h-4 w-4 text-green-500 animate-pulse" />
          <span>{{ stats.online_players }} online</span>
        </div>
      </div>

      <!-- Overview Cards -->
      <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
        <Card>
          <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
            <CardTitle class="text-sm font-medium">Total Players</CardTitle>
            <Users class="h-4 w-4 text-blue-500" />
          </CardHeader>
          <CardContent>
            <div class="text-2xl font-bold">{{ stats.total_players?.toLocaleString() }}</div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
            <CardTitle class="text-sm font-medium">Total Games</CardTitle>
            <Gamepad2 class="h-4 w-4 text-purple-500" />
          </CardHeader>
          <CardContent>
            <div class="text-2xl font-bold">{{ stats.total_games?.toLocaleString() }}</div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
            <CardTitle class="text-sm font-medium">Total Matches</CardTitle>
            <Swords class="h-4 w-4 text-orange-500" />
          </CardHeader>
          <CardContent>
            <div class="text-2xl font-bold">{{ stats.total_matches?.toLocaleString() }}</div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
            <CardTitle class="text-sm font-medium">Revenue</CardTitle>
            <Coins class="h-4 w-4 text-yellow-500" />
          </CardHeader>
          <CardContent>
            <div class="text-2xl font-bold">€{{ stats.total_revenue?.toLocaleString() }}</div>
          </CardContent>
        </Card>

        <Card class="border-green-500/30 bg-green-500/5">
          <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
            <CardTitle class="text-sm font-medium">Online Now</CardTitle>
            <Activity class="h-4 w-4 text-green-500" />
          </CardHeader>
          <CardContent>
            <div class="text-2xl font-bold text-green-600">{{ stats.online_players }}</div>
          </CardContent>
        </Card>

        <Card class="border-blue-500/30 bg-blue-500/5">
          <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
            <CardTitle class="text-sm font-medium">Active Games</CardTitle>
            <Zap class="h-4 w-4 text-blue-500" />
          </CardHeader>
          <CardContent>
            <div class="text-2xl font-bold text-blue-600">{{ stats.active_games }}</div>
          </CardContent>
        </Card>

        <Card class="border-purple-500/30 bg-purple-500/5">
          <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
            <CardTitle class="text-sm font-medium">Active Matches</CardTitle>
            <Swords class="h-4 w-4 text-purple-500" />
          </CardHeader>
          <CardContent>
            <div class="text-2xl font-bold text-purple-600">{{ stats.active_matches }}</div>
          </CardContent>
        </Card>
      </div>

      <!-- Tabs for different sections -->
      <Tabs v-model="currentTab" class="space-y-4">
        <TabsList class="grid w-full grid-cols-4">
          <TabsTrigger value="overview">Activity</TabsTrigger>
          <TabsTrigger value="revenue">Revenue</TabsTrigger>
          <TabsTrigger value="analytics">Analytics</TabsTrigger>
          <TabsTrigger value="tables">Details</TabsTrigger>
        </TabsList>

        <!-- Activity Tab -->
        <TabsContent value="overview" class="space-y-4">
          <div class="grid gap-4 lg:grid-cols-2">
            <Card class="lg:col-span-2">
              <CardHeader>
                <CardTitle class="flex items-center gap-2">
                  <TrendingUp class="h-5 w-5" />
                  Games & Matches (Last 30 Days)
                </CardTitle>
              </CardHeader>
              <CardContent>
                <div class="h-80">
                  <LineChart :chartData="activityChartData" />
                </div>
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle class="flex items-center gap-2">
                  <Users class="h-5 w-5" />
                  New Player Registrations
                </CardTitle>
              </CardHeader>
              <CardContent>
                <div class="h-64">
                  <LineChart :chartData="playersChartData" />
                </div>
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle class="flex items-center gap-2">
                  <Clock class="h-5 w-5" />
                  Activity by Hour of Day
                </CardTitle>
              </CardHeader>
              <CardContent>
                <div class="h-64">
                  <BarChart :chartData="hourlyActivityData" />
                </div>
              </CardContent>
            </Card>
          </div>
        </TabsContent>

        <!-- Revenue Tab -->
        <TabsContent value="revenue" class="space-y-4">
          <div class="grid gap-4 lg:grid-cols-3">
            <Card class="lg:col-span-2">
              <CardHeader>
                <CardTitle class="flex items-center gap-2">
                  <Coins class="h-5 w-5" />
                  Revenue Over Time
                </CardTitle>
              </CardHeader>
              <CardContent>
                <div class="h-80">
                  <LineChart :chartData="revenueChartData" />
                </div>
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle class="flex items-center gap-2">
                  <CreditCard class="h-5 w-5" />
                  By Payment Method
                </CardTitle>
              </CardHeader>
              <CardContent>
                <div class="h-80">
                  <PieChart :chartData="purchasesByMethodData" />
                </div>
              </CardContent>
            </Card>
          </div>

          <!-- Top Spenders Table -->
          <Card>
            <CardHeader>
              <CardTitle class="flex items-center gap-2">
                <Crown class="h-5 w-5 text-yellow-500" />
                Top Spenders
              </CardTitle>
            </CardHeader>
            <CardContent>
              <div class="overflow-x-auto">
                <table class="w-full text-sm">
                  <thead>
                    <tr class="border-b">
                      <th class="text-left py-3 px-2">#</th>
                      <th class="text-left py-3 px-2">Player</th>
                      <th class="text-left py-3 px-2">Email</th>
                      <th class="text-right py-3 px-2">Purchases</th>
                      <th class="text-right py-3 px-2">Total Spent</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr
                      v-for="(spender, i) in stats.tables?.top_spenders"
                      :key="spender.id"
                      class="border-b hover:bg-muted/50"
                    >
                      <td class="py-2 px-2 font-medium">{{ i + 1 }}</td>
                      <td class="py-2 px-2 font-medium">{{ spender.nickname }}</td>
                      <td class="py-2 px-2 text-muted-foreground">{{ spender.email }}</td>
                      <td class="py-2 px-2 text-right">{{ spender.purchase_count }}</td>
                      <td class="py-2 px-2 text-right font-bold text-green-600">
                        {{ formatCurrency(spender.total_spent) }}
                      </td>
                    </tr>
                    <tr v-if="!stats.tables?.top_spenders?.length">
                      <td colspan="5" class="py-8 text-center text-muted-foreground">
                        No purchase data available
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        <!-- Analytics Tab -->
        <TabsContent value="analytics" class="space-y-4">
          <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            <Card>
              <CardHeader>
                <CardTitle class="flex items-center gap-2">
                  <Gamepad2 class="h-5 w-5" />
                  Games by Type
                </CardTitle>
              </CardHeader>
              <CardContent>
                <div class="h-64">
                  <PieChart :chartData="gamesByTypeData" />
                </div>
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle class="flex items-center gap-2">
                  <Users class="h-5 w-5" />
                  Games by Mode
                </CardTitle>
              </CardHeader>
              <CardContent>
                <div class="h-64">
                  <PieChart :chartData="gamesByModeData" />
                </div>
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle class="flex items-center gap-2">
                  <Trophy class="h-5 w-5 text-yellow-500" />
                  Top Players
                </CardTitle>
              </CardHeader>
              <CardContent>
                <div class="space-y-2 max-h-64 overflow-y-auto">
                  <div
                    v-for="(player, i) in stats.tables?.top_players?.slice(0, 5)"
                    :key="player.id"
                    class="flex items-center gap-3 p-2 rounded-lg bg-muted/50"
                  >
                    <span
                      class="font-bold text-lg w-6 text-center"
                      :class="
                        i === 0
                          ? 'text-yellow-500'
                          : i === 1
                            ? 'text-gray-400'
                            : i === 2
                              ? 'text-amber-600'
                              : 'text-muted-foreground'
                      "
                    >
                      {{ i + 1 }}
                    </span>
                    <div class="flex-1 min-w-0">
                      <p class="font-medium truncate">{{ player.nickname }}</p>
                      <p class="text-xs text-muted-foreground">{{ player.total_games }} games</p>
                    </div>
                    <div class="text-right">
                      <p class="font-bold text-green-600">{{ player.wins }}</p>
                      <p class="text-xs text-muted-foreground">
                        {{ winRate(player.wins, player.total_games) }}
                      </p>
                    </div>
                  </div>
                </div>
              </CardContent>
            </Card>
          </div>
        </TabsContent>

        <!-- Detailed Tables Tab -->
        <TabsContent value="tables" class="space-y-4">
          <div class="grid gap-4 lg:grid-cols-2">
            <!-- Recent Purchases -->
            <Card>
              <CardHeader>
                <CardTitle class="flex items-center gap-2">
                  <Coins class="h-5 w-5" />
                  Recent Purchases
                </CardTitle>
              </CardHeader>
              <CardContent>
                <div class="overflow-x-auto">
                  <table class="w-full text-sm">
                    <thead>
                      <tr class="border-b">
                        <th class="text-left py-2 px-2">Player</th>
                        <th class="text-left py-2 px-2">Method</th>
                        <th class="text-right py-2 px-2">Amount</th>
                        <th class="text-right py-2 px-2">Date</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr
                        v-for="purchase in stats.tables?.recent_purchases"
                        :key="purchase.id"
                        class="border-b hover:bg-muted/50"
                      >
                        <td class="py-2 px-2 font-medium">{{ purchase.user?.nickname || '-' }}</td>
                        <td class="py-2 px-2 text-muted-foreground">{{ purchase.payment_type }}</td>
                        <td class="py-2 px-2 text-right text-green-600 font-medium">
                          {{ formatCurrency(purchase.euros) }}
                        </td>
                        <td class="py-2 px-2 text-right text-muted-foreground text-xs">
                          {{ formatDateTime(purchase.purchase_datetime) }}
                        </td>
                      </tr>
                      <tr v-if="!stats.tables?.recent_purchases?.length">
                        <td colspan="4" class="py-8 text-center text-muted-foreground">
                          No purchases yet
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </CardContent>
            </Card>

            <!-- Recent Games -->
            <Card>
              <CardHeader>
                <CardTitle class="flex items-center gap-2">
                  <Gamepad2 class="h-5 w-5" />
                  Recent Multiplayer Games
                </CardTitle>
              </CardHeader>
              <CardContent>
                <div class="overflow-x-auto">
                  <table class="w-full text-sm">
                    <thead>
                      <tr class="border-b">
                        <th class="text-left py-2 px-2">Players</th>
                        <th class="text-center py-2 px-2">Score</th>
                        <th class="text-left py-2 px-2">Winner</th>
                        <th class="text-right py-2 px-2">Date</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr
                        v-for="game in stats.tables?.recent_games"
                        :key="game.id"
                        class="border-b hover:bg-muted/50"
                      >
                        <td class="py-2 px-2">
                          <span class="font-medium">{{ game.player1?.nickname }}</span>
                          <span class="text-muted-foreground"> vs </span>
                          <span class="font-medium">{{ game.player2?.nickname }}</span>
                        </td>
                        <td class="py-2 px-2 text-center">
                          <span
                            :class="
                              game.player1_points > game.player2_points
                                ? 'text-green-600 font-bold'
                                : ''
                            "
                            >{{ game.player1_points }}</span
                          >
                          <span class="text-muted-foreground"> - </span>
                          <span
                            :class="
                              game.player2_points > game.player1_points
                                ? 'text-green-600 font-bold'
                                : ''
                            "
                            >{{ game.player2_points }}</span
                          >
                        </td>
                        <td class="py-2 px-2">
                          <span v-if="game.is_draw" class="text-yellow-600">Draw</span>
                          <span v-else class="text-green-600 font-medium">{{
                            game.winner?.nickname
                          }}</span>
                        </td>
                        <td class="py-2 px-2 text-right text-muted-foreground text-xs">
                          {{ formatDateTime(game.ended_at) }}
                        </td>
                      </tr>
                      <tr v-if="!stats.tables?.recent_games?.length">
                        <td colspan="4" class="py-8 text-center text-muted-foreground">
                          No games yet
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </CardContent>
            </Card>

            <!-- Recent Matches -->
            <Card class="lg:col-span-2">
              <CardHeader>
                <CardTitle class="flex items-center gap-2">
                  <Swords class="h-5 w-5" />
                  Recent Matches
                </CardTitle>
              </CardHeader>
              <CardContent>
                <div class="overflow-x-auto">
                  <table class="w-full text-sm">
                    <thead>
                      <tr class="border-b">
                        <th class="text-left py-2 px-2">Players</th>
                        <th class="text-center py-2 px-2">Type</th>
                        <th class="text-center py-2 px-2">Marks</th>
                        <th class="text-center py-2 px-2">Stake</th>
                        <th class="text-left py-2 px-2">Winner</th>
                        <th class="text-right py-2 px-2">Date</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr
                        v-for="match in stats.tables?.recent_matches"
                        :key="match.id"
                        class="border-b hover:bg-muted/50"
                      >
                        <td class="py-2 px-2">
                          <span class="font-medium">{{ match.player1?.nickname }}</span>
                          <span class="text-muted-foreground"> vs </span>
                          <span class="font-medium">{{ match.player2?.nickname }}</span>
                        </td>
                        <td class="py-2 px-2 text-center">Bisca {{ match.type }}</td>
                        <td class="py-2 px-2 text-center">
                          <span
                            :class="match.player1_marks >= 4 ? 'text-green-600 font-bold' : ''"
                            >{{ match.player1_marks }}</span
                          >
                          <span class="text-muted-foreground"> - </span>
                          <span
                            :class="match.player2_marks >= 4 ? 'text-green-600 font-bold' : ''"
                            >{{ match.player2_marks }}</span
                          >
                        </td>
                        <td class="py-2 px-2 text-center text-yellow-600 font-medium">
                          {{ match.stake || 0 }} coins
                        </td>
                        <td class="py-2 px-2 text-green-600 font-medium">
                          {{ match.winner?.nickname }}
                        </td>
                        <td class="py-2 px-2 text-right text-muted-foreground text-xs">
                          {{ formatDateTime(match.ended_at) }}
                        </td>
                      </tr>
                      <tr v-if="!stats.tables?.recent_matches?.length">
                        <td colspan="6" class="py-8 text-center text-muted-foreground">
                          No matches yet
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </CardContent>
            </Card>
          </div>
        </TabsContent>
      </Tabs>
    </div>
  </div>
</template>
