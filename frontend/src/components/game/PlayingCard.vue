<script setup>
import { computed } from 'vue'

const props = defineProps({
  suit: { type: String, required: true },
  rank: { type: String, required: true },
  faceDown: { type: Boolean, default: false },
  selected: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  small: { type: Boolean, default: false },
})

const emit = defineEmits(['click'])

const suitSymbols = {
  hearts: '♥',
  diamonds: '♦',
  clubs: '♣',
  spades: '♠',
}

const suitColors = {
  hearts: 'text-red-500',
  diamonds: 'text-red-500',
  clubs: 'text-foreground',
  spades: 'text-foreground',
}

const symbol = computed(() => suitSymbols[props.suit] || '?')
const color = computed(() => suitColors[props.suit] || 'text-foreground')

const displayRank = computed(() => {
  const ranks = { A: 'A', K: 'K', Q: 'Q', J: 'J', 7: '7' }
  return ranks[props.rank] || props.rank
})

const handleClick = () => {
  if (!props.disabled && !props.faceDown) {
    emit('click')
  }
}
</script>

<template>
  <div
    class="relative select-none transition-all duration-200"
    :class="[
      small ? 'w-12 h-16 text-xs' : 'w-16 h-24 sm:w-20 sm:h-28 text-sm',
      !disabled && !faceDown ? 'cursor-pointer hover:-translate-y-2' : '',
      selected ? 'ring-2 ring-primary -translate-y-2' : '',
      disabled ? 'opacity-50' : '',
    ]"
    @click="handleClick"
  >
    <!-- Card Face -->
    <div
      v-if="!faceDown"
      class="w-full h-full rounded-lg bg-card border border-border shadow-md flex flex-col justify-between p-1.5 sm:p-2"
    >
      <!-- Top Left -->
      <div class="flex flex-col items-start leading-none" :class="color">
        <span class="font-bold" :class="small ? 'text-xs' : 'text-base sm:text-lg'">{{
          displayRank
        }}</span>
        <span :class="small ? 'text-xs' : 'text-sm sm:text-base'">{{ symbol }}</span>
      </div>

      <!-- Center Symbol -->
      <div class="absolute inset-0 flex items-center justify-center" :class="color">
        <span :class="small ? 'text-2xl' : 'text-3xl sm:text-4xl'">{{ symbol }}</span>
      </div>

      <!-- Bottom Right (rotated) -->
      <div class="flex flex-col items-end leading-none rotate-180" :class="color">
        <span class="font-bold" :class="small ? 'text-xs' : 'text-base sm:text-lg'">{{
          displayRank
        }}</span>
        <span :class="small ? 'text-xs' : 'text-sm sm:text-base'">{{ symbol }}</span>
      </div>
    </div>

    <!-- Card Back -->
    <div
      v-else
      class="w-full h-full rounded-lg bg-gradient-to-br from-primary to-primary/80 border border-border shadow-md flex items-center justify-center"
    >
      <div
        class="w-3/4 h-3/4 rounded border-2 border-primary-foreground/30 flex items-center justify-center"
      >
        <div class="w-1/2 h-1/2 rounded bg-primary-foreground/20"></div>
      </div>
    </div>
  </div>
</template>
