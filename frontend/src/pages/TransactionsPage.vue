<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card'
import { useAuthStore } from '@/stores/auth'
import { useAPIStore } from '@/stores/api'
import { useSocketStore } from '@/stores/socket'
import {
  Coins,
  User,
  LogOut,
  ChevronDown,
  ArrowLeft,
  Plus,
  TrendingUp,
  TrendingDown,
  CreditCard,
  Gift,
  Gamepad2,
  Trophy,
  RefreshCw,
  ChevronLeft,
  ChevronRight,
} from 'lucide-vue-next'
import BuyCoinsDialog from '@/components/BuyCoinsDialog.vue'

const props = defineProps({
  class: { type: null, required: false },
})

const router = useRouter()
const authStore = useAuthStore()
const apiStore = useAPIStore()
const socketStore = useSocketStore()

const dropdownOpen = ref(false)
const buyDialogOpen = ref(false)
const transactions = ref([])
const loading = ref(true)
const currentPage = ref(1)
const lastPage = ref(1)
const totalTransactions = ref(0)

const user = computed(() => authStore.currentUser)
const userCoins = computed(() => user.value?.coins ?? 0)
const userName = computed(() => user.value?.name ?? 'User')
const userNickname = computed(() => user.value?.nickname ?? userName.value)
const userAvatar = computed(() => user.value?.photo_url ?? null)
const userInitials = computed(() => {
  const name = userName.value
  if (!name) return 'U'
  const parts = name.split(' ')
  if (parts.length >= 2) {
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
  }
  return name.substring(0, 2).toUpperCase()
})

const toggleDropdown = () => {
  dropdownOpen.value = !dropdownOpen.value
}

const closeDropdown = () => {
  dropdownOpen.value = false
}

const goToProfile = () => {
  closeDropdown()
  router.push('/profile')
}

const handleLogout = async () => {
  closeDropdown()
  socketStore.disconnect()
  await authStore.logout()
  router.push('/login')
}

const fetchTransactions = async (page = 1) => {
  loading.value = true
  try {
    const response = await apiStore.getTransactions(page)
    transactions.value = response.data.data
    currentPage.value = response.data.current_page
    lastPage.value = response.data.last_page
    totalTransactions.value = response.data.total
  } catch (error) {
    console.error('Failed to fetch transactions:', error)
  } finally {
    loading.value = false
  }
}

const prevPage = () => {
  if (currentPage.value > 1) {
    fetchTransactions(currentPage.value - 1)
  }
}

const nextPage = () => {
  if (currentPage.value < lastPage.value) {
    fetchTransactions(currentPage.value + 1)
  }
}

const getTransactionIcon = (type) => {
  const icons = {
    Bonus: Gift,
    'Coin purchase': CreditCard,
    'Game fee': Gamepad2,
    'Match stake': Trophy,
    'Game payout': Gamepad2,
    'Match payout': Trophy,
  }
  return icons[type?.name] || Coins
}

const getTransactionColor = (coins) => {
  return coins > 0 ? 'text-green-500' : 'text-red-500'
}

const formatDate = (dateString) => {
  const date = new Date(dateString)
  return new Intl.DateTimeFormat('en-US', {
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date)
}

const onPurchaseSuccess = async () => {
  await authStore.refreshUser()
  await fetchTransactions(1)
}

onMounted(() => {
  fetchTransactions()
})
</script>

<template>
  <div :class="cn('min-h-screen flex flex-col bg-background', props.class)" @click="closeDropdown">
    <!-- Header -->
    <header
      class="border-b sticky top-0 z-50 bg-background/95 backdrop-blur supports-[backdrop-filter]:bg-background/60"
    >
      <div class="container flex h-16 items-center justify-between px-4 md:px-6">
        <div class="flex items-center gap-4">
          <Button variant="ghost" size="icon" @click="router.push('/dashboard')">
            <ArrowLeft class="h-5 w-5" />
          </Button>
          <div class="font-bold text-xl tracking-tighter">Transactions</div>
        </div>

        <div class="flex items-center gap-6">
          <div class="flex items-center gap-2 bg-muted px-3 py-1.5 rounded-full">
            <Coins class="h-5 w-5 text-yellow-500" />
            <span class="font-semibold">{{ userCoins }}</span>
          </div>

          <div class="relative" @click.stop>
            <button
              @click="toggleDropdown"
              class="flex items-center gap-2 cursor-pointer hover:opacity-80 transition-opacity"
            >
              <div
                v-if="userAvatar"
                class="w-9 h-9 rounded-full overflow-hidden ring-2 ring-border"
              >
                <img :src="userAvatar" :alt="userName" class="w-full h-full object-cover" />
              </div>
              <div
                v-else
                class="w-9 h-9 rounded-full bg-primary text-primary-foreground flex items-center justify-center text-sm font-medium ring-2 ring-border"
              >
                {{ userInitials }}
              </div>
              <ChevronDown
                class="h-4 w-4 text-muted-foreground transition-transform duration-200"
                :class="{ 'rotate-180': dropdownOpen }"
              />
            </button>

            <Transition
              enter-active-class="transition ease-out duration-100"
              enter-from-class="transform opacity-0 scale-95"
              enter-to-class="transform opacity-100 scale-100"
              leave-active-class="transition ease-in duration-75"
              leave-from-class="transform opacity-100 scale-100"
              leave-to-class="transform opacity-0 scale-95"
            >
              <div
                v-if="dropdownOpen"
                class="absolute right-0 mt-2 w-56 rounded-md border bg-card shadow-lg ring-1 ring-black ring-opacity-5"
              >
                <div class="p-3 border-b">
                  <p class="font-medium text-sm">{{ userName }}</p>
                  <p class="text-xs text-muted-foreground">@{{ userNickname }}</p>
                </div>
                <div class="py-1">
                  <button
                    @click="goToProfile"
                    class="flex w-full items-center gap-3 px-4 py-2 text-sm hover:bg-accent cursor-pointer transition-colors"
                  >
                    <User class="h-4 w-4" />
                    My Profile
                  </button>
                  <button
                    @click="handleLogout"
                    class="flex w-full items-center gap-3 px-4 py-2 text-sm text-destructive hover:bg-accent cursor-pointer transition-colors"
                  >
                    <LogOut class="h-4 w-4" />
                    Logout
                  </button>
                </div>
              </div>
            </Transition>
          </div>
        </div>
      </div>
    </header>

    <main class="flex-1">
      <div class="container px-4 py-8 md:py-12">
        <!-- Balance Card -->
        <div class="grid gap-6 md:grid-cols-3 mb-8">
          <Card
            class="md:col-span-2 bg-gradient-to-br from-primary/10 via-background to-background border-none shadow-lg"
          >
            <CardContent class="p-6">
              <div class="flex items-center justify-between">
                <div>
                  <p class="text-sm text-muted-foreground mb-1">Your Balance</p>
                  <div class="flex items-center gap-3">
                    <Coins class="h-10 w-10 text-yellow-500" />
                    <span class="text-5xl font-bold tracking-tight">{{ userCoins }}</span>
                    <span class="text-2xl text-muted-foreground">coins</span>
                  </div>
                </div>
                <Button size="lg" class="gap-2 shadow-lg" @click="buyDialogOpen = true">
                  <Plus class="h-5 w-5" />
                  Buy Coins
                </Button>
              </div>
            </CardContent>
          </Card>

          <Card class="border-none shadow-lg">
            <CardContent class="p-6 flex flex-col justify-center h-full">
              <p class="text-sm text-muted-foreground mb-2">Total Transactions</p>
              <p class="text-3xl font-bold">{{ totalTransactions }}</p>
              <p class="text-xs text-muted-foreground mt-1">All time</p>
            </CardContent>
          </Card>
        </div>

        <!-- Transactions List -->
        <Card class="border-none shadow-lg">
          <CardHeader class="flex flex-row items-center justify-between pb-4">
            <div>
              <CardTitle class="text-xl">Transaction History</CardTitle>
              <CardDescription>Your recent coin movements</CardDescription>
            </div>
            <Button
              variant="ghost"
              size="icon"
              @click="fetchTransactions(currentPage)"
              :disabled="loading"
            >
              <RefreshCw class="h-4 w-4" :class="{ 'animate-spin': loading }" />
            </Button>
          </CardHeader>
          <CardContent>
            <!-- Loading State -->
            <div v-if="loading" class="flex items-center justify-center py-12">
              <RefreshCw class="h-8 w-8 animate-spin text-muted-foreground" />
            </div>

            <!-- Empty State -->
            <div v-else-if="transactions.length === 0" class="text-center py-12">
              <Coins class="h-12 w-12 mx-auto text-muted-foreground mb-4" />
              <p class="text-lg font-medium">No transactions yet</p>
              <p class="text-muted-foreground mb-4">Buy some coins to get started!</p>
              <Button @click="buyDialogOpen = true">Buy Coins</Button>
            </div>

            <!-- Transactions Table -->
            <div v-else class="space-y-3">
              <div
                v-for="tx in transactions"
                :key="tx.id"
                class="flex items-center justify-between p-4 rounded-lg bg-muted/50 hover:bg-muted transition-colors"
              >
                <div class="flex items-center gap-4">
                  <div
                    class="w-10 h-10 rounded-full flex items-center justify-center"
                    :class="tx.coins > 0 ? 'bg-green-500/10' : 'bg-red-500/10'"
                  >
                    <component
                      :is="getTransactionIcon(tx.type)"
                      class="h-5 w-5"
                      :class="tx.coins > 0 ? 'text-green-500' : 'text-red-500'"
                    />
                  </div>
                  <div>
                    <p class="font-medium">{{ tx.type?.name || 'Transaction' }}</p>
                    <p class="text-sm text-muted-foreground">
                      {{ formatDate(tx.transaction_datetime) }}
                    </p>
                  </div>
                </div>
                <div class="flex items-center gap-2">
                  <component
                    :is="tx.coins > 0 ? TrendingUp : TrendingDown"
                    class="h-4 w-4"
                    :class="getTransactionColor(tx.coins)"
                  />
                  <span class="font-bold text-lg" :class="getTransactionColor(tx.coins)">
                    {{ tx.coins > 0 ? '+' : '' }}{{ tx.coins }}
                  </span>
                </div>
              </div>

              <!-- Pagination -->
              <div v-if="lastPage > 1" class="flex items-center justify-between pt-4 border-t">
                <p class="text-sm text-muted-foreground">
                  Page {{ currentPage }} of {{ lastPage }}
                </p>
                <div class="flex items-center gap-2">
                  <Button
                    variant="outline"
                    size="icon"
                    @click="prevPage"
                    :disabled="currentPage === 1"
                  >
                    <ChevronLeft class="h-4 w-4" />
                  </Button>
                  <Button
                    variant="outline"
                    size="icon"
                    @click="nextPage"
                    :disabled="currentPage === lastPage"
                  >
                    <ChevronRight class="h-4 w-4" />
                  </Button>
                </div>
              </div>
            </div>
          </CardContent>
        </Card>
      </div>
    </main>

    <!-- Buy Coins Dialog -->
    <BuyCoinsDialog v-model:open="buyDialogOpen" @success="onPurchaseSuccess" />
  </div>
</template>
