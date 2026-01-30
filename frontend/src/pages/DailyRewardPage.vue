<script setup>
import { ref, onMounted, computed, onUnmounted } from 'vue'
import { LuckyWheel } from '@lucky-canvas/vue'
import { useAPIStore } from '@/stores/api'
import { useAuthStore } from '@/stores/auth'
import { toast } from 'vue-sonner'
import { Timer, Sparkles, Coins, PartyPopper } from 'lucide-vue-next'

const apiStore = useAPIStore()
const authStore = useAuthStore()
const myLucky = ref(null)

const prizes = ref([])
const isLoading = ref(true)
const isSpinning = ref(false)
const showResult = ref(false)
const wonAmount = ref(0)
const now = ref(new Date())
let timerInterval = null

// --- VISUAL CONFIGURATION ---
const blocks = [
  { padding: '15px', background: '#0f172a' },
  { padding: '2px', background: '#334155' },
]

const buttons = [
  {
    radius: '30%',
    background: '#1e293b',
    pointer: true,
    fonts: [
      {
        text: 'SPIN',
        top: '-10px',
        fontColor: '#ffffff',
        fontSize: '16px',
        fontWeight: '900',
      },
    ],
  },
]

// --- LOGIC ---
const nextSpinDate = computed(() => {
  if (!authStore.currentUser?.last_daily_reward_at) return null
  const lastDate = new Date(authStore.currentUser.last_daily_reward_at)
  return new Date(lastDate.getTime() + 24 * 60 * 60 * 1000)
})

const canSpin = computed(() => {
  if (!nextSpinDate.value) return true
  return now.value >= nextSpinDate.value
})

const countdownText = computed(() => {
  if (canSpin.value) return null
  const diff = nextSpinDate.value - now.value
  const hours = Math.floor(diff / (1000 * 60 * 60))
  const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60))
  const seconds = Math.floor((diff % (1000 * 60)) / 1000)
  return `${hours}h ${minutes}m ${seconds}s`
})

const fetchOptions = async () => {
  try {
    const res = await apiStore.getDailyRewardOptions()
    prizes.value = res.data.map((opt) => ({
      id: opt.id,
      background: opt.color,
      value: Number(opt.value),
      fonts: [
        {
          text: opt.label,
          top: '15%',
          fontSize: '14px',
          fontWeight: 'bold',
          fontColor: '#ffffff',
        },
      ],
    }))
  } catch {
    toast.error('Error loading prizes.')
  } finally {
    isLoading.value = false
  }
}

const startSpin = async () => {
  if (!canSpin.value || isSpinning.value) return

  try {
    isSpinning.value = true
    showResult.value = false
    const res = await apiStore.spinDailyReward()
    const winnerId = res.data.prize.id

    myLucky.value.play()
    const index = prizes.value.findIndex((p) => p.id === winnerId)

    setTimeout(() => {
      myLucky.value.stop(index)
    }, 3000)
  } catch (err) {
    isSpinning.value = false
    toast.error(err.response?.data?.message || 'Error while spinning.')
  }
}

const onEnd = async (prize) => {
  isSpinning.value = false

  wonAmount.value = Number(prize.value) || 0

  // Update local data immediately for quick feedback
  const currentBalance = Number(authStore.currentUser.coins_balance) || 0
  const newBalance = currentBalance + wonAmount.value
  const nowIso = new Date().toISOString()

  authStore.updateUserLocalData({
    coins_balance: newBalance,
    last_daily_reward_at: nowIso,
  })

  // Refresh user data from API to ensure sync across all components
  await authStore.refreshUser()

  // Show result screen
  showResult.value = true
}

const closeResult = () => {
  showResult.value = false
}

onMounted(() => {
  fetchOptions()
  timerInterval = setInterval(() => {
    now.value = new Date()
  }, 1000)
})

onUnmounted(() => clearInterval(timerInterval))
</script>

<template>
  <div class="flex flex-col items-center justify-center min-h-[80vh] p-4 bg-transparent">
    <div class="text-center mb-10 space-y-2">
      <h1
        class="text-5xl font-black tracking-tighter uppercase flex items-center justify-center gap-3 italic"
      >
        <Sparkles class="text-yellow-500 w-10 h-10" /> Daily Wheel
      </h1>
      <p class="text-slate-500 font-medium">Your daily chance to win free coins!</p>
    </div>

    <div v-if="isLoading" class="flex flex-col items-center gap-4">
      <div
        class="w-72 h-72 border-4 border-slate-200 border-t-slate-800 rounded-full animate-spin"
      ></div>
      <p class="text-slate-400 animate-pulse">Loading wheel...</p>
    </div>

    <div v-else class="relative group">
      <div
        class="absolute -inset-4 bg-yellow-500/10 rounded-full blur-3xl group-hover:bg-yellow-500/20 transition-all"
      ></div>

      <!-- Countdown overlay when can't spin -->
      <div
        v-if="!canSpin && !showResult"
        class="absolute inset-0 z-20 bg-slate-950/80 backdrop-blur-sm rounded-full flex flex-col items-center justify-center text-white p-6 text-center border-4 border-slate-800"
      >
        <Timer class="w-14 h-14 mb-3 text-yellow-500 animate-bounce" />
        <span class="text-sm uppercase tracking-widest text-slate-400 font-bold">Available in</span>
        <p class="font-mono text-3xl font-black text-yellow-500">{{ countdownText }}</p>
      </div>

      <!-- Result overlay after spin -->
      <div
        v-if="showResult"
        class="absolute inset-0 z-30 bg-slate-950/95 backdrop-blur-sm rounded-full flex flex-col items-center justify-center text-white p-6 text-center border-4 border-yellow-500 animate-in zoom-in duration-300"
      >
        <PartyPopper class="w-16 h-16 mb-4 text-yellow-500" />
        <span class="text-sm uppercase tracking-widest text-slate-400 font-bold mb-2"
          >You Won!</span
        >
        <div class="flex items-center gap-2 text-4xl font-black text-yellow-500 mb-4">
          <Coins class="w-10 h-10" />
          <span>+{{ wonAmount }}</span>
        </div>
        <p class="text-sm text-slate-400 mb-4">Coins added to your balance</p>

        <div class="text-center mt-2">
          <span class="text-xs uppercase tracking-wider text-slate-500">Come back in</span>
          <p class="font-mono text-xl font-bold text-yellow-400">{{ countdownText || '24h' }}</p>
        </div>

        <button
          @click="closeResult"
          class="mt-4 px-6 py-2 bg-yellow-500 text-slate-900 font-bold rounded-lg hover:bg-yellow-400 transition-colors"
        >
          Close
        </button>
      </div>

      <LuckyWheel
        ref="myLucky"
        width="360px"
        height="360px"
        :blocks="blocks"
        :prizes="prizes"
        :buttons="buttons"
        @start="startSpin"
        @end="onEnd"
        class="relative z-10"
      />
    </div>
  </div>
</template>

<style scoped>
:deep(.lucky-canvas) {
  filter: drop-shadow(0 20px 30px rgba(0, 0, 0, 0.15));
}
</style>
