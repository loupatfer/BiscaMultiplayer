<script setup>
import PlayingCard from './PlayingCard.vue'

const props = defineProps({
  cards: { type: Array, default: () => [] },
  faceDown: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  selectedCardId: { type: String, default: null },
  fanOut: { type: Boolean, default: true },
  playableCardIds: { type: Array, default: null }, // null = all playable
})

const emit = defineEmits(['card-click'])

// Check if a specific card is playable
const isCardPlayable = (card) => {
  if (props.playableCardIds === null) return true
  return props.playableCardIds.includes(card.id)
}

const handleCardClick = (card) => {
  if (!props.faceDown && !props.disabled && isCardPlayable(card)) {
    emit('card-click', card)
  }
}
</script>

<template>
  <div class="flex items-end justify-center">
    <div class="flex" :class="fanOut ? '-space-x-8 sm:-space-x-10' : 'gap-2'">
      <div
        v-for="(card, index) in cards"
        :key="card.id"
        class="transition-transform duration-200"
        :style="fanOut ? { transform: `rotate(${(index - (cards.length - 1) / 2) * 5}deg)` } : {}"
      >
        <PlayingCard
          :suit="card.suit"
          :rank="card.rank"
          :face-down="faceDown"
          :disabled="disabled || !isCardPlayable(card)"
          :selected="card.id === selectedCardId"
          @click="handleCardClick(card)"
        />
      </div>
    </div>
  </div>
</template>
