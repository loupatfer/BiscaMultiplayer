<script setup>
import { ref, onMounted, watch, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { toast } from 'vue-sonner'
import {
  Search,
  ChevronLeft,
  ChevronRight,
  Coins,
  Loader2,
  RotateCcw,
  ArrowLeft,
  TrendingUp,
  TrendingDown,
  Gift,
  ShoppingCart,
  Swords,
  Trophy,
} from 'lucide-vue-next'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useAPIStore } from '@/stores/api'

const route = useRoute()
const router = useRouter()
const apiStore = useAPIStore()

// State
const transactions = ref([])
const isLoading = ref(true)
const pagination = ref({ current_page: 1, last_page: 1, total: 0 })
const selectedUser = ref(null)

// Filters
const filters = ref({
  search: '',
  user_id: route.query.user_id || '',
  type_id: '',
  page: 1,
})

// Transaction type icons (IDs from database)
// 1: Bonus, 2: Coin purchase, 3: Game fee, 4: Match stake, 5: Game payout, 6: Match payout, 7: Daily Reward
const typeIcons = {
  1: { icon: Gift, class: 'text-purple-500', label: 'Bonus' },
  2: { icon: ShoppingCart, class: 'text-green-500', label: 'Purchase' },
  3: { icon: Coins, class: 'text-orange-500', label: 'Game Fee' },
  4: { icon: Swords, class: 'text-red-500', label: 'Match Stake' },
  5: { icon: Coins, class: 'text-blue-500', label: 'Game Payout' },
  6: { icon: Trophy, class: 'text-yellow-500', label: 'Match Payout' },
  7: { icon: Gift, class: 'text-pink-500', label: 'Daily Reward' },
}

const getTypeInfo = (typeId) => {
  return typeIcons[typeId] || { icon: Coins, class: 'text-muted-foreground', label: 'Unknown' }
}

const fetchTransactions = async () => {
  isLoading.value = true
  try {
    const response = await apiStore.getAdminTransactions(filters.value)
    transactions.value = response.data.data || []
    pagination.value = {
      current_page: response.data.current_page || 1,
      last_page: response.data.last_page || 1,
      total: response.data.total || 0,
    }

    // Set selected user info if filtering by user
    if (filters.value.user_id && transactions.value.length > 0) {
      selectedUser.value = transactions.value[0].user
    } else if (!filters.value.user_id) {
      selectedUser.value = null
    }
  } catch (error) {
    toast.error('Error loading transactions')
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const resetFilters = () => {
  filters.value = {
    search: '',
    user_id: '',
    type_id: '',
    page: 1,
  }
  selectedUser.value = null
  router.replace({ query: {} })
  fetchTransactions()
}

const displayedPages = computed(() => {
  const current = pagination.value.current_page
  const last = pagination.value.last_page
  const delta = 2
  const range = []
  const rangeWithDots = []
  let l
  for (let i = 1; i <= last; i++) {
    if (i === 1 || i === last || (i >= current - delta && i <= current + delta)) range.push(i)
  }
  for (const i of range) {
    if (l) {
      if (i - l === 2) rangeWithDots.push(l + 1)
      else if (i - l !== 1) rangeWithDots.push('...')
    }
    rangeWithDots.push(i)
    l = i
  }
  return rangeWithDots
})

const changePage = (p) => {
  if (p === '...' || p < 1 || p > pagination.value.last_page) return
  filters.value.page = p
  fetchTransactions()
}

const formatDate = (dateString) => {
  if (!dateString) return '-'
  return new Intl.DateTimeFormat('pt-PT', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(new Date(dateString))
}

const goBack = () => {
  router.push('/admin')
}

watch(
  () => route.query.user_id,
  (newVal) => {
    if (newVal) {
      filters.value.user_id = newVal
      filters.value.page = 1
      fetchTransactions()
    }
  },
)

onMounted(fetchTransactions)
</script>

<template>
  <div class="p-8 space-y-6 max-w-6xl mx-auto">
    <!-- Header -->
    <div class="flex items-center gap-4">
      <Button variant="ghost" size="sm" @click="goBack" class="gap-2">
        <ArrowLeft class="w-4 h-4" />
        Back
      </Button>
      <div class="flex-1">
        <h1 class="text-2xl font-bold">Coin Transactions</h1>
        <p class="text-sm text-muted-foreground">
          <template v-if="selectedUser">
            Showing transactions for
            <span class="font-semibold text-foreground">{{ selectedUser.nickname }}</span>
            <span class="text-xs">({{ selectedUser.email }})</span>
          </template>
          <template v-else> All platform transactions </template>
        </p>
      </div>
    </div>

    <!-- Filters -->
    <div
      class="grid grid-cols-1 md:grid-cols-4 gap-4 bg-card p-4 border rounded-xl shadow-sm items-end"
    >
      <div class="md:col-span-2 space-y-1.5">
        <label class="text-xs font-semibold text-muted-foreground ml-1">Search User</label>
        <div class="relative">
          <Search class="absolute left-3 top-2.5 h-4 w-4 text-muted-foreground" />
          <Input
            v-model="filters.search"
            placeholder="Name, nickname or email..."
            class="pl-9"
            @keyup.enter="fetchTransactions"
          />
        </div>
      </div>

      <div class="space-y-1.5">
        <label class="text-xs font-semibold text-muted-foreground ml-1">Transaction Type</label>
        <select
          v-model="filters.type_id"
          class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm focus:ring-1 focus:ring-primary outline-none"
          @change="fetchTransactions"
        >
          <option value="">All Types</option>
          <option value="6">Match Payout</option>
          <option value="4">Match Stake</option>
          <option value="5">Game Payout</option>
          <option value="3">Game Fee</option>
          <option value="1,7">Bonus + Daily Rewards</option>
          <option value="2">Purchases</option>
        </select>
      </div>

      <div class="flex gap-2">
        <Button variant="outline" @click="resetFilters" class="gap-2 flex-1">
          <RotateCcw class="w-4 h-4" />
          Reset
        </Button>
        <Button @click="fetchTransactions" class="flex-1"> Search </Button>
      </div>
    </div>

    <!-- Transactions Table -->
    <div class="border rounded-xl bg-card shadow-sm overflow-hidden min-h-96 flex flex-col">
      <div class="overflow-auto grow">
        <table class="w-full text-sm text-left">
          <thead
            class="bg-muted/50 border-b text-[11px] uppercase font-bold text-muted-foreground tracking-wider"
          >
            <tr>
              <th class="p-4">Date</th>
              <th class="p-4">User</th>
              <th class="p-4">Type</th>
              <th class="p-4 text-right">Coins</th>
              <th class="p-4">Details</th>
            </tr>
          </thead>

          <tbody class="divide-y">
            <tr v-if="isLoading">
              <td colspan="5" class="p-20 text-center">
                <Loader2 class="h-8 w-8 animate-spin mx-auto mb-2 text-primary" />
                <p class="text-muted-foreground animate-pulse">Loading transactions...</p>
              </td>
            </tr>

            <tr v-else-if="transactions.length === 0">
              <td colspan="5" class="p-20 text-center text-muted-foreground italic">
                No transactions found.
              </td>
            </tr>

            <tr v-for="tx in transactions" :key="tx.id" class="hover:bg-muted/30 transition-colors">
              <td class="p-4 text-xs text-muted-foreground font-mono">
                {{ formatDate(tx.transaction_datetime) }}
              </td>
              <td class="p-4">
                <div class="flex flex-col">
                  <span class="font-semibold">{{ tx.user?.nickname || '-' }}</span>
                  <span class="text-[10px] text-muted-foreground">{{ tx.user?.email || '' }}</span>
                </div>
              </td>
              <td class="p-4">
                <div class="flex items-center gap-2">
                  <component
                    :is="getTypeInfo(tx.coin_transaction_type_id).icon"
                    class="w-4 h-4"
                    :class="getTypeInfo(tx.coin_transaction_type_id).class"
                  />
                  <span class="text-xs font-medium">{{
                    tx.type?.name || getTypeInfo(tx.coin_transaction_type_id).label
                  }}</span>
                </div>
              </td>
              <td class="p-4 text-right">
                <div
                  class="inline-flex items-center gap-1.5 font-mono font-bold"
                  :class="tx.coins >= 0 ? 'text-green-600' : 'text-red-600'"
                >
                  <TrendingUp v-if="tx.coins >= 0" class="w-3 h-3" />
                  <TrendingDown v-else class="w-3 h-3" />
                  <Coins class="w-3 h-3" />
                  {{ tx.coins >= 0 ? '+' : '' }}{{ tx.coins }}
                </div>
              </td>
              <td class="p-4 text-xs text-muted-foreground">
                <template v-if="tx.match_id">Match #{{ tx.match_id }}</template>
                <template v-else-if="tx.game_id">Game #{{ tx.game_id }}</template>
                <template v-else-if="tx.custom">{{ JSON.stringify(tx.custom) }}</template>
                <template v-else>—</template>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div class="p-4 border-t bg-muted/20 flex items-center justify-between">
        <p class="text-[11px] text-muted-foreground italic">
          Total: <span class="font-bold text-foreground">{{ pagination.total }}</span> transactions
        </p>
        <div class="flex items-center gap-1">
          <Button
            variant="ghost"
            size="sm"
            :disabled="filters.page === 1"
            @click="changePage(filters.page - 1)"
            class="h-8 w-8 p-0"
          >
            <ChevronLeft class="h-4 w-4" />
          </Button>
          <template v-for="(page, idx) in displayedPages" :key="idx">
            <Button
              v-if="page !== '...'"
              size="sm"
              :variant="filters.page === page ? 'default' : 'ghost'"
              @click="changePage(page)"
              class="h-8 w-8 p-0 text-xs font-medium"
              >{{ page }}</Button
            >
            <span v-else class="px-2 text-muted-foreground text-xs italic">...</span>
          </template>
          <Button
            variant="ghost"
            size="sm"
            :disabled="filters.page === pagination.last_page"
            @click="changePage(filters.page + 1)"
            class="h-8 w-8 p-0"
          >
            <ChevronRight class="h-4 w-4" />
          </Button>
        </div>
      </div>
    </div>
  </div>
</template>
