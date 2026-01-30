/**
 * Bisca Game Engine for WebSocket Server
 * Port of PHP BiscaEngine to JavaScript
 */

const SUITS = ["hearts", "diamonds", "clubs", "spades"];
const RANKS = ["2", "3", "4", "5", "6", "7", "Q", "J", "K", "A"];

// Card point values
const CARD_POINTS = {
  A: 11,
  7: 10,
  K: 4,
  J: 3,
  Q: 2,
  2: 0,
  3: 0,
  4: 0,
  5: 0,
  6: 0,
};

// Card strength for comparison (higher = stronger)
const CARD_STRENGTH = {
  A: 10,
  7: 9,
  K: 8,
  J: 7,
  Q: 6,
  6: 5,
  5: 4,
  4: 3,
  3: 2,
  2: 1,
};

/**
 * Create a 40-card deck (no 8, 9, 10)
 */
export function createDeck() {
  const deck = [];
  for (const suit of SUITS) {
    for (const rank of RANKS) {
      deck.push({
        id: `${rank}_${suit}`,
        suit,
        rank,
      });
    }
  }
  return deck;
}

/**
 * Shuffle deck using Fisher-Yates
 */
export function shuffle(deck) {
  const shuffled = [...deck];
  for (let i = shuffled.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [shuffled[i], shuffled[j]] = [shuffled[j], shuffled[i]];
  }
  return shuffled;
}

/**
 * Deal cards for a game
 * @param {string} type - '3' for Bisca de 3, '9' for Bisca de 9
 */
export function deal(type = "3") {
  const cardsPerPlayer = type === "9" ? 9 : 3;
  const deck = shuffle(createDeck());

  const player1Hand = deck.splice(0, cardsPerPlayer);
  const player2Hand = deck.splice(0, cardsPerPlayer);
  const trumpCard = deck.pop();

  return {
    player1_hand: player1Hand,
    player2_hand: player2Hand,
    stock: deck,
    trump_card: trumpCard,
    trump_suit: trumpCard.suit,
  };
}

/**
 * Get point value of a card
 */
export function getCardPoints(card) {
  return CARD_POINTS[card.rank] || 0;
}

/**
 * Get strength of a card
 */
export function getCardStrength(card) {
  return CARD_STRENGTH[card.rank] || 0;
}

/**
 * Resolve a trick - determine winner
 * @param {object} card1 - First card played (leader)
 * @param {object} card2 - Second card played
 * @param {string} trumpSuit - The trump suit
 * @returns {number} 1 if card1 wins, 2 if card2 wins
 */
export function resolveTrick(card1, card2, trumpSuit) {
  // Same suit - higher strength wins
  if (card1.suit === card2.suit) {
    return getCardStrength(card1) > getCardStrength(card2) ? 1 : 2;
  }

  // Different suits - trump wins
  if (card1.suit === trumpSuit) return 1;
  if (card2.suit === trumpSuit) return 2;

  // Neither is trump - leader wins
  return 1;
}

/**
 * Calculate total points from a pile of cards
 */
export function calculatePoints(cards) {
  return cards.reduce((sum, card) => sum + getCardPoints(card), 0);
}

/**
 * Calculate marks from points
 * 61-90 = 1 mark (risca/moca)
 * 91-119 = 2 marks (capote)
 * 120 = 4 marks (bandeira - instant match win)
 */
export function calculateMarks(points) {
  if (points >= 120) return 4; // Bandeira - instant match win
  if (points >= 91) return 2; // Capote
  if (points >= 61) return 1; // Basic win
  return 0;
}

/**
 * Check if we're in final phase (stock empty)
 */
export function isInFinalPhase(stock) {
  return !stock || stock.length === 0;
}

/**
 * Check if a card can be played
 */
export function canPlayCard(card, hand, leadCard, mustFollowSuit) {
  if (!leadCard) return true; // Leading - any card valid
  if (!mustFollowSuit) return true; // Not in final phase

  // Must follow suit if able
  const hasLeadSuit = hand.some((c) => c.suit === leadCard.suit);
  if (!hasLeadSuit) return true; // Can't follow suit

  return card.suit === leadCard.suit; // Must play same suit
}

/**
 * Draw cards from stock
 */
export function drawFromStock(stock) {
  if (!stock || stock.length === 0) {
    return { winner_card: null, loser_card: null, stock: [] };
  }

  const winnerCard = stock.pop();
  const loserCard = stock.length > 0 ? stock.pop() : null;

  return { winner_card: winnerCard, loser_card: loserCard, stock };
}

/**
 * Check if game is over
 */
export function isGameOver(player1Hand, player2Hand) {
  return player1Hand.length === 0 && player2Hand.length === 0;
}

export { CARD_POINTS, CARD_STRENGTH };
