<script setup>
import { ref, computed, watch, onUnmounted } from 'vue'
import PlayingCard from './PlayingCard.vue'
import Hand from './Hand.vue'
import { Clock, AlertCircle } from 'lucide-vue-next'

const props = defineProps({
  gameState: { type: Object, required: true },
  loading: { type: Boolean, default: false },
})

const emit = defineEmits(['play-card'])

const selectedCardId = defineModel('selectedCardId', { type: String, default: null })

// Trick result display state
const showTrickResult = ref(false)

// Get the lead card from the current trick (opponent's card when they led)
const leadCard = computed(() => {
  const trick = props.gameState.current_trick || []
  if (trick.length === 1) {
    // One card on table - that's the lead card
    return trick[0].card
  }
  return null
})

// Compute which cards are playable (follow suit validation)
const playableCardIds = computed(() => {
  const hand = props.gameState.my_hand || []

  // If not in final phase, all cards are playable
  if (!props.gameState.must_follow_suit) {
    return hand.map((c) => c.id)
  }

  // If leading (no lead card), all cards are playable
  if (!leadCard.value) {
    return hand.map((c) => c.id)
  }

  // Must follow suit if possible
  const leadSuit = leadCard.value.suit
  const cardsOfLeadSuit = hand.filter((c) => c.suit === leadSuit)

  // If we have cards of the lead suit, only those are playable
  if (cardsOfLeadSuit.length > 0) {
    return cardsOfLeadSuit.map((c) => c.id)
  }

  // Otherwise, all cards are playable
  return hand.map((c) => c.id)
})
const lastTrickWinner = ref(null)
let resultTimer = null

const handleCardClick = (card) => {
  if (!props.gameState.is_my_turn || props.loading || showTrickResult.value) return

  // Check if card is playable (follow suit validation)
  if (!playableCardIds.value.includes(card.id)) {
    return // Can't play this card - must follow suit
  }

  if (selectedCardId.value === card.id) {
    emit('play-card', card)
    selectedCardId.value = null
  } else {
    selectedCardId.value = card.id
  }
}

const playSelectedCard = () => {
  if (selectedCardId.value && !showTrickResult.value) {
    const card = props.gameState.my_hand.find((c) => c.id === selectedCardId.value)
    if (card) {
      emit('play-card', card)
      selectedCardId.value = null
    }
  }
}

// Cards currently on table (for display)
const displayedTrickCards = computed(() => {
  // During result display, show last completed trick
  if (showTrickResult.value && props.gameState.last_completed_trick?.length === 2) {
    return props.gameState.last_completed_trick
  }
  // Otherwise show current trick
  return props.gameState.current_trick || []
})

const myPlayedCard = computed(() => {
  const myCard = displayedTrickCards.value.find((t) => t.player === 1)
  return myCard?.card || null
})

const opponentPlayedCard = computed(() => {
  const oppCard = displayedTrickCards.value.find((t) => t.player === 2)
  return oppCard?.card || null
})

// Trick winner message
const trickWinnerMessage = computed(() => {
  if (!showTrickResult.value || !lastTrickWinner.value) return null
  if (lastTrickWinner.value === 1) return 'You won!'
  return props.gameState.is_bot_game ? 'Bot won!' : 'Opponent won!'
})

const trickWinnerClass = computed(() => {
  return lastTrickWinner.value === 1 ? 'bg-green-500 text-white' : 'bg-red-500 text-white'
})

// Watch for new trick completion (last_completed_trick changes with 2 cards)
watch(
  () => props.gameState.last_completed_trick,
  (newTrick, oldTrick) => {
    // New trick just completed
    if (newTrick?.length === 2 && props.gameState.last_trick_winner) {
      // Check if this is a new trick (different from what we were showing)
      const isNewTrick =
        !oldTrick ||
        oldTrick.length !== 2 ||
        newTrick[0]?.card?.id !== oldTrick[0]?.card?.id ||
        newTrick[1]?.card?.id !== oldTrick[1]?.card?.id

      if (isNewTrick) {
        lastTrickWinner.value = props.gameState.last_trick_winner
        showTrickResult.value = true

        // Clear after 1.5 seconds
        if (resultTimer) clearTimeout(resultTimer)
        resultTimer = setTimeout(() => {
          showTrickResult.value = false
          lastTrickWinner.value = null
        }, 1500)
      }
    }
  },
  { deep: true },
)

// Cleanup timer on unmount
onUnmounted(() => {
  if (resultTimer) clearTimeout(resultTimer)
})

const suitSymbols = {
  hearts: '♥',
  diamonds: '♦',
  clubs: '♣',
  spades: '♠',
}
</script>

<template>
  <div class="flex flex-col h-full">
    <!-- Opponent Area (Top) -->
    <div class="flex-shrink-0 flex flex-col items-center py-4">
      <div class="text-sm text-muted-foreground mb-2 flex items-center gap-2">
        <span class="font-medium">{{ gameState.is_bot_game ? 'Bot' : 'Opponent' }}</span>
        <span class="bg-muted px-2 py-0.5 rounded text-xs">
          {{ gameState.opponent_points }} pts
        </span>
        <span
          v-if="!gameState.is_my_turn && !gameState.game_over && !showTrickResult"
          class="flex items-center gap-1 text-primary"
        >
          <Clock class="w-3 h-3 animate-pulse" />
          Thinking...
        </span>
      </div>

      <!-- Opponent's Hand (face down) -->
      <div class="flex -space-x-10">
        <div v-for="i in gameState.opponent_card_count" :key="i">
          <PlayingCard suit="hearts" rank="A" face-down small />
        </div>
      </div>
    </div>

    <!-- Table Area (Center) -->
    <div class="flex-1 flex items-center justify-center">
      <div
        class="relative w-full max-w-xl aspect-video bg-gradient-to-br from-green-800 to-green-900 rounded-2xl border-4 border-green-950 shadow-xl p-4"
      >
        <!-- Trump Card & Stock (Left) -->
        <div class="absolute left-4 top-1/2 -translate-y-1/2 flex flex-col items-center gap-2">
          <div class="relative">
            <!-- Stock Pile -->
            <div v-if="gameState.stock_count > 0" class="relative">
              <div
                v-for="i in Math.min(gameState.stock_count, 5)"
                :key="i"
                class="absolute"
                :style="{ top: `-${i}px`, left: `-${i}px` }"
              >
                <PlayingCard suit="hearts" rank="A" face-down small />
              </div>
              <PlayingCard suit="hearts" rank="A" face-down small />
            </div>

            <!-- Trump Card (underneath) -->
            <div
              v-if="gameState.trump_card"
              class="absolute -bottom-2 -right-6 rotate-90 opacity-90"
            >
              <PlayingCard
                :suit="gameState.trump_card.suit"
                :rank="gameState.trump_card.rank"
                small
                disabled
              />
            </div>
          </div>

          <div class="text-xs text-green-300 font-medium">Stock: {{ gameState.stock_count }}</div>
        </div>

        <!-- Played Cards (Center) -->
        <div class="absolute inset-0 flex items-center justify-center">
          <div class="flex flex-col items-center gap-2">
            <!-- Trick Winner Message -->
            <Transition
              enter-active-class="transition duration-300 ease-out"
              enter-from-class="opacity-0 scale-90 -translate-y-2"
              enter-to-class="opacity-100 scale-100 translate-y-0"
              leave-active-class="transition duration-200 ease-in"
              leave-from-class="opacity-100 scale-100"
              leave-to-class="opacity-0 scale-90"
            >
              <div
                v-if="showTrickResult && trickWinnerMessage"
                class="text-sm font-bold px-4 py-2 rounded-full shadow-lg"
                :class="trickWinnerClass"
              >
                {{ trickWinnerMessage }}
              </div>
            </Transition>

            <div class="flex items-center gap-8">
              <!-- Opponent's played card -->
              <div class="flex flex-col items-center gap-1">
                <span class="text-xs text-green-300">{{
                  gameState.is_bot_game ? 'Bot' : 'Opponent'
                }}</span>
                <Transition
                  enter-active-class="transition-all duration-400 ease-out"
                  enter-from-class="opacity-0 -translate-y-12 scale-90"
                  enter-to-class="opacity-100 translate-y-0 scale-100"
                  leave-active-class="transition-all duration-300 ease-in"
                  leave-from-class="opacity-100 scale-100"
                  leave-to-class="opacity-0 scale-75"
                >
                  <div
                    v-if="opponentPlayedCard"
                    :key="opponentPlayedCard.id"
                    :class="{
                      'ring-4 ring-red-400 rounded-lg shadow-lg shadow-red-500/50':
                        showTrickResult && lastTrickWinner === 2,
                    }"
                  >
                    <PlayingCard
                      :suit="opponentPlayedCard.suit"
                      :rank="opponentPlayedCard.rank"
                      disabled
                    />
                  </div>
                </Transition>
                <div
                  v-if="!opponentPlayedCard"
                  class="w-20 h-28 rounded-lg border-2 border-dashed border-green-600/50"
                ></div>
              </div>

              <!-- My played card -->
              <div class="flex flex-col items-center gap-1">
                <span class="text-xs text-green-300">You</span>
                <Transition
                  enter-active-class="transition-all duration-400 ease-out"
                  enter-from-class="opacity-0 translate-y-12 scale-90"
                  enter-to-class="opacity-100 translate-y-0 scale-100"
                  leave-active-class="transition-all duration-300 ease-in"
                  leave-from-class="opacity-100 scale-100"
                  leave-to-class="opacity-0 scale-75"
                >
                  <div
                    v-if="myPlayedCard"
                    :key="myPlayedCard.id"
                    :class="{
                      'ring-4 ring-green-400 rounded-lg shadow-lg shadow-green-500/50':
                        showTrickResult && lastTrickWinner === 1,
                    }"
                  >
                    <PlayingCard :suit="myPlayedCard.suit" :rank="myPlayedCard.rank" disabled />
                  </div>
                </Transition>
                <div
                  v-if="!myPlayedCard"
                  class="w-20 h-28 rounded-lg border-2 border-dashed border-green-600/50"
                ></div>
              </div>
            </div>
          </div>
        </div>

        <!-- Trump Indicator -->
        <div
          v-if="gameState.trump_suit"
          class="absolute top-4 right-4 flex items-center gap-2 bg-black/30 px-3 py-1.5 rounded-full"
        >
          <span class="text-xs text-green-300">Trump:</span>
          <span
            class="text-xl"
            :class="{
              'text-red-400':
                gameState.trump_suit === 'hearts' || gameState.trump_suit === 'diamonds',
              'text-white': gameState.trump_suit === 'clubs' || gameState.trump_suit === 'spades',
            }"
          >
            {{ suitSymbols[gameState.trump_suit] }}
          </span>
        </div>

        <!-- Must Follow Suit Warning -->
        <div
          v-if="gameState.must_follow_suit"
          class="absolute bottom-4 right-4 flex items-center gap-1 text-yellow-400 text-xs bg-black/30 px-2 py-1 rounded"
        >
          <AlertCircle class="w-3 h-3" />
          Must follow suit
        </div>
      </div>
    </div>

    <!-- Player Area (Bottom) -->
    <div class="flex-shrink-0 flex flex-col items-center py-4">
      <div class="text-sm text-muted-foreground mb-2 flex items-center gap-2">
        <span class="font-medium">You</span>
        <span class="bg-muted px-2 py-0.5 rounded text-xs"> {{ gameState.my_points }} pts </span>
        <span
          v-if="gameState.is_my_turn && !gameState.game_over && !showTrickResult"
          class="text-primary font-medium"
        >
          Your turn!
        </span>
      </div>

      <!-- My Hand -->
      <Hand
        :cards="gameState.my_hand || []"
        :disabled="!gameState.is_my_turn || loading || showTrickResult"
        :selected-card-id="selectedCardId"
        :playable-card-ids="playableCardIds"
        @card-click="handleCardClick"
      />

      <!-- Play Button -->
      <Transition
        enter-active-class="transition duration-200"
        enter-from-class="opacity-0 translate-y-2"
        enter-to-class="opacity-100 translate-y-0"
      >
        <button
          v-if="selectedCardId && gameState.is_my_turn && !showTrickResult"
          @click="playSelectedCard"
          class="mt-4 px-6 py-2 bg-primary text-primary-foreground rounded-lg font-medium shadow-lg hover:bg-primary/90 transition-colors"
          :disabled="loading"
        >
          {{ loading ? 'Playing...' : 'Play Card' }}
        </button>
      </Transition>
    </div>
  </div>
</template>
