<script setup>
import { ref, onMounted, watch, computed } from 'vue'
import { useRouter } from 'vue-router'
import { toast } from 'vue-sonner'
import {
  UserPlus,
  ShieldCheck,
  ShieldAlert,
  Trash2,
  UserCheck,
  UserMinus,
  Search,
  ChevronLeft,
  ChevronRight,
  Coins,
  Loader2,
  RotateCcw,
  ArrowUpNarrowWide,
  ArrowDownWideNarrow,
  ReceiptText,
  AlertTriangle,
} from 'lucide-vue-next'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useAPIStore } from '@/stores/api'
import { useAuthStore } from '@/stores/auth'
import AdminStats from '@/pages/AdminStatisticsPage.vue'

const router = useRouter()
const apiStore = useAPIStore()
const authStore = useAuthStore()

// --- STATE ---
const users = ref([])
const isLoading = ref(true)
const pagination = ref({ current_page: 1, last_page: 1, total: 0 })

// --- MODAL STATE ---
const isDeleteModalOpen = ref(false)
const userToDelete = ref(null)

// --- FILTERS ---
const filters = ref({
  search: '',
  type: 'all',
  status: 'all',
  sort_by: 'alphabetical',
  order: 'asc',
  page: 1,
})

const fetchUsers = async () => {
  isLoading.value = true
  users.value = []
  try {
    const response = await apiStore.getUsers(filters.value)
    users.value = response.data.data || []
    pagination.value = {
      current_page: response.data.current_page || 1,
      last_page: response.data.last_page || 1,
      total: response.data.total || 0,
    }
  } catch {
    toast.error('Error loading users list.')
  } finally {
    isLoading.value = false
  }
}

const resetFilters = () => {
  filters.value = {
    search: '',
    type: 'all',
    status: 'all',
    sort_by: 'alphabetical',
    order: 'asc',
    page: 1,
  }
  fetchUsers()
}

const toggleOrder = () => {
  filters.value.order = filters.value.order === 'asc' ? 'desc' : 'asc'
  fetchUsers()
}

// --- PAGINATION LOGIC ---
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

watch(
  () => [filters.value.type, filters.value.status, filters.value.sort_by],
  () => {
    filters.value.page = 1
    fetchUsers()
  },
)

// --- ACTIONS ---
const toggleUserBlock = async (user) => {
  try {
    await apiStore.toggleBlock(user.id)
    toast.success('Status updated.')
    fetchUsers()
  } catch {
    toast.error('Failed to toggle block status.')
  }
}

const openDeleteModal = (user) => {
  const isTrashed = user.deleted_at !== null
  if (isTrashed && user.has_activity) {
    toast.error('Permanent deletion blocked: User has activity history.')
    return
  }
  userToDelete.value = user
  isDeleteModalOpen.value = true
}

const closeDeleteModal = () => {
  isDeleteModalOpen.value = false
  userToDelete.value = null
}

const confirmDelete = async () => {
  if (!userToDelete.value) return
  try {
    await apiStore.adminDeleteUser(userToDelete.value.id)
    toast.success(userToDelete.value.deleted_at ? 'Permanently erased.' : 'Moved to trash.')
    fetchUsers()
  } catch (error) {
    toast.error(error.response?.data?.message || 'Error deleting user.')
  } finally {
    closeDeleteModal()
  }
}

const goToTransactions = (userId) => {
  router.push({ name: 'admin-transactions', query: { user_id: userId } })
}

const formatDate = (dateString) => {
  if (!dateString) return 'Never'
  return new Intl.DateTimeFormat('en-GB', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  }).format(new Date(dateString))
}

const changePage = (p) => {
  if (p === '...' || p < 1 || p > pagination.value.last_page) return
  filters.value.page = p
  fetchUsers()
}

onMounted(fetchUsers)
</script>

<template>
  <div class="p-8 space-y-6">
    <div class="flex justify-between items-center text-foreground mb-4">
      <h1 class="text-3xl font-bold tracking-tight">Admin Dashboard</h1>
      <div class="flex gap-2">
        <Button @click="router.push('/admin/create')" class="gap-2 shadow-sm">
          <UserPlus class="w-4 h-4" /> New Admin
        </Button>
      </div>
    </div>

    <section>
      <h2 class="text-xl font-semibold mb-4 tracking-tight">Platform Overview</h2>
      <AdminStats />
    </section>

    <div class="border-t my-6"></div>

    <div class="flex justify-between items-center text-foreground">
      <h2 class="text-xl font-semibold tracking-tight">User Management</h2>
      <div class="flex gap-2">
        <Button
          variant="outline"
          @click="resetFilters"
          title="Reset Filters"
          class="gap-2 shadow-sm"
        >
          <RotateCcw class="w-4 h-4" /> Reset Filters
        </Button>
        <Button
          variant="outline"
          @click="router.push('/admin/transactions')"
          class="gap-2 shadow-sm"
        >
          <Coins class="w-4 h-4" /> Transactions
        </Button>
        <Button variant="outline" @click="router.push('/admin/history')" class="gap-2 shadow-sm">
          <ReceiptText class="w-4 h-4" /> Game History
        </Button>
        <Button @click="router.push('/admin/create')" class="gap-2 shadow-sm">
          <UserPlus class="w-4 h-4" /> New Admin
        </Button>
      </div>
    </div>

    <div
      class="grid grid-cols-1 md:grid-cols-6 gap-4 bg-card p-4 border rounded-xl shadow-sm items-end"
    >
      <div class="md:col-span-2 space-y-1.5">
        <label class="text-xs font-semibold text-muted-foreground ml-1">Search User</label>
        <div class="relative">
          <Search class="absolute left-3 top-2.5 h-4 w-4 text-muted-foreground" />
          <Input
            v-model="filters.search"
            placeholder="Name, nickname or email..."
            class="pl-9"
            @keyup.enter="fetchUsers"
          />
        </div>
      </div>

      <div class="space-y-1.5">
        <label class="text-xs font-semibold text-muted-foreground ml-1">Role</label>
        <select
          v-model="filters.type"
          class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm focus:ring-1 focus:ring-primary outline-none"
        >
          <option value="all">All Roles</option>
          <option value="A">Admins</option>
          <option value="P">Players</option>
        </select>
      </div>

      <div class="space-y-1.5">
        <label class="text-xs font-semibold text-muted-foreground ml-1">Status</label>
        <select
          v-model="filters.status"
          class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm focus:ring-1 focus:ring-primary outline-none"
        >
          <option value="all">All Status</option>
          <option value="active">Active</option>
          <option value="blocked">Blocked</option>
          <option value="trashed">Removed (Trash)</option>
        </select>
      </div>

      <div class="md:col-span-2 flex items-end gap-2">
        <div class="grow space-y-1.5">
          <label class="text-xs font-semibold text-muted-foreground ml-1">Sort By</label>
          <select
            v-model="filters.sort_by"
            class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm focus:ring-1 focus:ring-primary outline-none"
          >
            <option value="alphabetical">Alphabetical</option>
            <option value="coins">Coins Balance</option>
            <option value="created">Registration Date</option>
          </select>
        </div>
        <Button
          variant="outline"
          class="h-10 w-10 p-0"
          @click="toggleOrder"
          :title="filters.order === 'asc' ? 'Ascending' : 'Descending'"
        >
          <ArrowUpNarrowWide v-if="filters.order === 'asc'" class="h-4 w-4" />
          <ArrowDownWideNarrow v-else class="h-4 w-4" />
        </Button>
      </div>
    </div>

    <div class="border rounded-xl bg-card shadow-sm overflow-hidden min-h-125 flex flex-col">
      <div class="overflow-auto grow">
        <table class="w-full text-sm text-left">
          <thead
            class="bg-muted/50 border-b text-[11px] uppercase font-bold text-muted-foreground tracking-wider"
          >
            <tr>
              <th class="p-4">User</th>
              <th class="p-4">Email</th>
              <th class="p-4 text-center">Coins</th>
              <th class="p-4 text-center">Type</th>
              <th class="p-4">Status</th>
              <th class="p-4">Joined</th>
              <th class="p-4 text-right">Actions</th>
            </tr>
          </thead>

          <tbody class="divide-y">
            <tr v-if="isLoading">
              <td colspan="7" class="p-32 text-center">
                <Loader2 class="h-8 w-8 animate-spin mx-auto mb-2 text-primary" />
                <p class="text-muted-foreground animate-pulse">Fetching users...</p>
              </td>
            </tr>

            <tr v-else-if="users.length === 0">
              <td colspan="7" class="p-20 text-center text-muted-foreground italic">
                No users found.
              </td>
            </tr>

            <tr
              v-for="user in users"
              :key="user.id"
              :class="{ 'opacity-50 bg-muted/10': user.deleted_at }"
              class="hover:bg-muted/30 group transition-colors"
            >
              <td class="p-4">
                <div class="flex items-center gap-3">
                  <div
                    class="w-9 h-9 rounded-full bg-secondary border flex items-center justify-center overflow-hidden shrink-0"
                  >
                    <img
                      v-if="user.photo_url"
                      :src="user.photo_url"
                      class="object-cover w-full h-full"
                    />
                    <span v-else class="font-bold text-xs uppercase">{{
                      user.nickname?.slice(0, 2)
                    }}</span>
                  </div>
                  <div class="flex flex-col">
                    <span class="font-bold text-foreground">{{ user.name }}</span>
                    <span class="text-[10px] text-muted-foreground italic"
                      >@{{ user.nickname }}</span
                    >
                  </div>
                </div>
              </td>
              <td class="p-4 text-muted-foreground text-xs">{{ user.email }}</td>
              <td class="p-4 text-center">
                <div
                  v-if="user.type === 'P'"
                  class="inline-flex items-center gap-1.5 font-mono font-bold text-yellow-600"
                >
                  <Coins class="h-3 w-3" /> {{ user.coins_balance ?? 0 }}
                </div>
                <span v-else class="text-muted-foreground/30">—</span>
              </td>
              <td class="p-4 text-center">
                <span
                  :class="
                    user.type === 'A' ? 'bg-blue-100 text-blue-700' : 'bg-slate-100 text-slate-700'
                  "
                  class="px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-tighter"
                >
                  {{ user.type === 'A' ? 'Admin' : 'Player' }}
                </span>
              </td>
              <td class="p-4 text-[10px] font-black uppercase">
                <span v-if="user.deleted_at" class="text-red-700 flex items-center gap-1"
                  ><Trash2 class="w-3 h-3" /> Removed</span
                >
                <span v-else-if="user.blocked" class="text-orange-600 flex items-center gap-1"
                  ><ShieldAlert class="w-3 h-3" /> Blocked</span
                >
                <span v-else class="text-green-600 flex items-center gap-1"
                  ><ShieldCheck class="w-3 h-3" /> Active</span
                >
              </td>
              <td class="p-4 text-[11px] text-muted-foreground font-mono">
                {{ formatDate(user.created_at) }}
              </td>
              <td class="p-4 text-right">
                <div class="flex justify-end gap-2">
                  <Button
                    variant="ghost"
                    size="sm"
                    @click="goToTransactions(user.id)"
                    title="View Transactions"
                    class="h-8 w-8 p-0"
                  >
                    <ReceiptText class="h-4 w-4 text-muted-foreground" />
                  </Button>

                  <Button
                    variant="outline"
                    size="sm"
                    @click="toggleUserBlock(user)"
                    :disabled="user.type === 'A' || user.deleted_at"
                    class="h-8"
                  >
                    <UserCheck v-if="user.blocked" class="h-4 w-4 text-green-600" />
                    <UserMinus v-else class="h-4 w-4 text-orange-600" />
                  </Button>

                  <Button
                    variant="destructive"
                    size="sm"
                    @click="openDeleteModal(user)"
                    :disabled="
                      user.id === authStore.currentUserID || (user.deleted_at && user.has_activity)
                    "
                    class="h-8"
                  >
                    <Trash2 class="h-4 w-4" />
                  </Button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="p-4 border-t bg-muted/20 flex items-center justify-between">
        <p class="text-[11px] text-muted-foreground italic">
          Total: <span class="font-bold text-foreground">{{ pagination.total }}</span> users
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

    <div
      v-if="isDeleteModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm transition-all animate-in fade-in duration-200"
    >
      <div
        class="bg-card w-full max-w-md border rounded-xl shadow-2xl overflow-hidden animate-in zoom-in-95 duration-200"
      >
        <div class="p-6">
          <div class="flex items-center gap-4 mb-4">
            <div class="p-3 bg-red-100 rounded-full">
              <AlertTriangle class="h-6 w-6 text-red-600" />
            </div>
            <div>
              <h3 class="text-lg font-bold">Confirm Deletion</h3>
              <p class="text-sm text-muted-foreground">
                User: <span class="font-semibold text-foreground">{{ userToDelete?.name }}</span>
              </p>
            </div>
          </div>

          <p class="text-sm text-muted-foreground mb-6 leading-relaxed">
            <template v-if="userToDelete?.deleted_at">
              This user is already in the trash. Deleting now will
              <strong>permanently erase</strong> them from the database. This action
              <span class="text-red-600 font-bold uppercase underline">cannot be undone</span>.
            </template>
            <template v-else>
              Are you sure you want to move this user to the trash? They will lose access to the
              platform immediately, but their history will be preserved.
            </template>
          </p>

          <div class="flex justify-end gap-3">
            <Button variant="outline" @click="closeDeleteModal">Cancel</Button>
            <Button variant="destructive" @click="confirmDelete">
              {{ userToDelete?.deleted_at ? 'Permanently Delete' : 'Move to Trash' }}
            </Button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
