<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useSocketStore } from '@/stores/socket'
import {
  Coins,
  User,
  LogOut,
  ChevronDown,
  LayoutDashboard,
  ShieldCheck,
  Gift,
} from 'lucide-vue-next'

const router = useRouter()
const authStore = useAuthStore()
const socketStore = useSocketStore()

const dropdownOpen = ref(false)
const now = ref(new Date())
let timerInterval = null

const user = computed(() => authStore.currentUser)
const userCoins = computed(() => authStore.currentUser?.coins_balance ?? 0)
const userName = computed(() => authStore.currentUser?.name ?? 'User')
const userNickname = computed(() => authStore.currentUser?.nickname ?? userName.value)
const userAvatar = computed(() => authStore.currentUser?.photo_url ?? null)
const isAdmin = computed(() => authStore.currentUser?.type === 'A')

const canSpin = computed(() => {
  if (isAdmin.value) return false
  if (!user.value?.last_daily_reward_at) return true

  const lastRewardDate = new Date(user.value.last_daily_reward_at)
  const nextAvailableDate = new Date(lastRewardDate.getTime() + 24 * 60 * 60 * 1000)
  return now.value >= nextAvailableDate
})

const homeRoute = computed(() => (isAdmin.value ? '/admin' : '/dashboard'))

const userInitials = computed(() => {
  const name = userName.value
  if (!name) return 'U'
  const parts = name.split(' ')
  return parts.length >= 2
    ? (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
    : name.substring(0, 2).toUpperCase()
})

const toggleDropdown = () => (dropdownOpen.value = !dropdownOpen.value)
const closeDropdown = () => (dropdownOpen.value = false)

const handleOutsideClick = (event) => {
  if (dropdownOpen.value && !event.target.closest('.user-dropdown-container')) {
    closeDropdown()
  }
}

onMounted(() => {
  window.addEventListener('click', handleOutsideClick)
  timerInterval = setInterval(() => {
    now.value = new Date()
  }, 60000)
})

onUnmounted(() => {
  window.removeEventListener('click', handleOutsideClick)
  clearInterval(timerInterval)
})

const handleLogout = async () => {
  closeDropdown()
  socketStore.disconnect()
  await authStore.logout()
  router.push('/login')
}
</script>

<template>
  <header class="border-b sticky top-0 z-50 bg-background/95 backdrop-blur shadow-sm">
    <div class="container flex h-16 items-center justify-between px-4 md:px-6 mx-auto">
      <div class="flex items-center gap-2 font-bold text-xl tracking-tighter">
        <router-link :to="homeRoute" class="hover:text-primary transition-colors">
          Bisca
        </router-link>
      </div>

      <div class="flex items-center gap-2 md:gap-4">
        <router-link
          v-if="!isAdmin"
          to="/daily-reward"
          title="Daily Reward"
          class="relative flex items-center justify-center p-2 rounded-full hover:bg-muted transition-colors group"
        >
          <Gift class="h-6 w-6 text-primary group-hover:scale-110 transition-transform" />

          <span v-if="canSpin" class="absolute top-1 right-1 flex h-3 w-3">
            <span
              class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"
            ></span>
            <span
              class="relative inline-flex rounded-full h-3 w-3 bg-red-600 border border-white"
            ></span>
          </span>
        </router-link>

        <div class="flex items-center gap-4 md:gap-6">
          <router-link
            v-if="!isAdmin"
            to="/transactions"
            class="flex items-center gap-2 bg-muted px-3 py-1.5 rounded-full hover:bg-muted/80 transition-colors"
          >
            <Coins class="h-5 w-5 text-yellow-500" />
            <span class="font-semibold">{{ userCoins }}</span>
          </router-link>

          <div class="relative user-dropdown-container">
            <button
              @click.stop="toggleDropdown"
              class="flex items-center gap-2 cursor-pointer hover:opacity-80 transition-opacity"
            >
              <div class="relative">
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
                <div
                  v-if="isAdmin"
                  class="absolute -top-1 -right-1 bg-blue-600 rounded-full p-0.5 border-2 border-background"
                >
                  <ShieldCheck class="h-3 w-3 text-white" />
                </div>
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
                class="absolute right-0 mt-2 w-56 rounded-md border bg-card shadow-lg ring-1 ring-black ring-opacity-5 z-60"
              >
                <div class="p-3 border-b flex flex-col gap-1">
                  <div class="flex items-center gap-2">
                    <p class="font-medium text-sm leading-none">{{ userName }}</p>
                    <span
                      v-if="isAdmin"
                      class="bg-blue-100 text-blue-700 text-[10px] px-1.5 py-0.5 rounded font-bold uppercase"
                    >
                      Admin
                    </span>
                  </div>
                  <p class="text-xs text-muted-foreground">@{{ userNickname }}</p>
                </div>

                <div class="py-1 text-foreground">
                  <router-link
                    v-if="!isAdmin"
                    to="/dashboard"
                    @click="closeDropdown"
                    class="flex items-center gap-3 px-4 py-2 text-sm hover:bg-accent transition-colors"
                  >
                    <LayoutDashboard class="h-4 w-4" /> Dashboard
                  </router-link>

                  <router-link
                    v-if="isAdmin"
                    to="/admin"
                    @click="closeDropdown"
                    class="flex items-center gap-3 px-4 py-2 text-sm hover:bg-accent transition-colors"
                  >
                    <ShieldCheck class="h-4 w-4 text-blue-600" /> Dashboard
                  </router-link>

                  <router-link
                    to="/profile"
                    @click="closeDropdown"
                    class="flex items-center gap-3 px-4 py-2 text-sm hover:bg-accent transition-colors"
                  >
                    <User class="h-4 w-4" /> My Profile
                  </router-link>

                  <div class="border-t my-1"></div>

                  <button
                    @click="handleLogout"
                    class="flex w-full items-center gap-3 px-4 py-2 text-sm text-destructive hover:bg-accent transition-colors cursor-pointer"
                  >
                    <LogOut class="h-4 w-4" /> Logout
                  </button>
                </div>
              </div>
            </Transition>
          </div>
        </div>
      </div>
    </div>
  </header>
</template>
