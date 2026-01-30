<?php

namespace App\Services;

/**
 * BiscaEngine - Core game logic for the Bisca card game.
 * 
 * Rules:
 * - 40-card deck (no 8, 9, 10)
 * - Card values: Ace=11, 7=10, K=4, J=3, Q=2, others=0
 * - Total points in deck: 120
 * - 61+ points to win
 * - Marks: 61-90=1, 91-119=2, 120=3 (bandeira)
 */
class BiscaEngine
{
    // Card suits
    public const SUITS = ['hearts', 'diamonds', 'clubs', 'spades'];
    
    // Card ranks (in order of strength for trick resolution)
    // Note: 7 (Bisca) is stronger than King
    public const RANKS = ['2', '3', '4', '5', '6', 'Q', 'J', 'K', '7', 'A'];
    
    // Card point values
    public const POINT_VALUES = [
        'A' => 11,
        '7' => 10,
        'K' => 4,
        'J' => 3,
        'Q' => 2,
        '2' => 0,
        '3' => 0,
        '4' => 0,
        '5' => 0,
        '6' => 0,
    ];

    /**
     * Create a new 40-card deck.
     * Each card is represented as ['suit' => string, 'rank' => string]
     */
    public static function createDeck(): array
    {
        $deck = [];
        foreach (self::SUITS as $suit) {
            foreach (self::RANKS as $rank) {
                $deck[] = [
                    'suit' => $suit,
                    'rank' => $rank,
                    'id' => $suit . '_' . $rank,
                ];
            }
        }
        return $deck;
    }

    /**
     * Shuffle a deck using Fisher-Yates algorithm.
     */
    public static function shuffle(array $deck): array
    {
        $n = count($deck);
        for ($i = $n - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$deck[$i], $deck[$j]] = [$deck[$j], $deck[$i]];
        }
        return $deck;
    }

    /**
     * Deal cards to players.
     * Returns ['player1' => [], 'player2' => [], 'stock' => [], 'trump' => card]
     */
    public static function deal(string $type = '3'): array
    {
        $cardsPerPlayer = $type === '9' ? 9 : 3;
        
        $deck = self::shuffle(self::createDeck());
        
        $player1Hand = [];
        $player2Hand = [];
        
        // Deal alternating cards
        for ($i = 0; $i < $cardsPerPlayer * 2; $i++) {
            if ($i % 2 === 0) {
                $player1Hand[] = array_shift($deck);
            } else {
                $player2Hand[] = array_shift($deck);
            }
        }
        
        // Trump card is the last card of the remaining stock
        $trumpCard = end($deck);
        
        return [
            'player1_hand' => $player1Hand,
            'player2_hand' => $player2Hand,
            'stock' => $deck,
            'trump_card' => $trumpCard,
            'trump_suit' => $trumpCard['suit'],
        ];
    }

    /**
     * Get the point value of a card.
     */
    public static function getCardPoints(array $card): int
    {
        return self::POINT_VALUES[$card['rank']] ?? 0;
    }

    /**
     * Get the strength of a card (for comparing same-suit cards).
     * Higher number = stronger card.
     */
    public static function getCardStrength(array $card): int
    {
        return array_search($card['rank'], self::RANKS);
    }

    /**
     * Determine the winner of a trick.
     * 
     * Rules:
     * - If same suit: higher strength wins
     * - If different suits and one is trump: trump wins
     * - Otherwise: first card (leader) wins
     * 
     * @param array $card1 First card played (leader)
     * @param array $card2 Second card played
     * @param string $trumpSuit The trump suit
     * @return int 1 if card1 wins, 2 if card2 wins
     */
    public static function resolveTrick(array $card1, array $card2, string $trumpSuit): int
    {
        $suit1 = $card1['suit'];
        $suit2 = $card2['suit'];
        
        // Same suit: compare strength
        if ($suit1 === $suit2) {
            return self::getCardStrength($card1) > self::getCardStrength($card2) ? 1 : 2;
        }
        
        // Different suits: check for trump
        if ($suit2 === $trumpSuit) {
            return 2; // Second player played trump
        }
        
        // First card wins (leader advantage when no trump)
        return 1;
    }

    /**
     * Calculate total points from a pile of cards.
     */
    public static function calculatePoints(array $cards): int
    {
        return array_reduce($cards, function ($total, $card) {
            return $total + self::getCardPoints($card);
        }, 0);
    }

    /**
     * Calculate marks from game points.
     * 61-90 = 1 mark (risca/moca)
     * 91-119 = 2 marks (capote)
     * 120 = 4 marks (bandeira - instant match win)
     * 
     * @param int $points Winner's points
     * @return int Number of marks (1, 2, or 4)
     */
    public static function calculateMarks(int $points): int
    {
        if ($points >= 120) {
            return 4; // Bandeira - instant match win
        }
        if ($points >= 91) {
            return 2; // Capote
        }
        if ($points >= 61) {
            return 1; // Normal win
        }
        return 0; // Draw or loss
    }

    /**
     * Determine game winner.
     * 
     * @param int $player1Points
     * @param int $player2Points
     * @return int|null 1, 2, or null for draw
     */
    public static function determineWinner(int $player1Points, int $player2Points): ?int
    {
        if ($player1Points > $player2Points && $player1Points >= 61) {
            return 1;
        }
        if ($player2Points > $player1Points && $player2Points >= 61) {
            return 2;
        }
        if ($player1Points === $player2Points || ($player1Points < 61 && $player2Points < 61)) {
            return null; // Draw
        }
        return $player1Points >= 61 ? 1 : 2;
    }

    /**
     * Check if a card can be played (always true in Bisca unless in final phase).
     * 
     * @param array $card Card to play
     * @param array $hand Player's hand
     * @param array|null $leadCard Card led in this trick (null if leading)
     * @param bool $mustFollowSuit Whether player must follow suit (final phase)
     * @return bool
     */
    public static function canPlayCard(array $card, array $hand, ?array $leadCard, bool $mustFollowSuit): bool
    {
        // Card must be in hand
        $inHand = false;
        foreach ($hand as $handCard) {
            if ($handCard['id'] === $card['id']) {
                $inHand = true;
                break;
            }
        }
        if (!$inHand) {
            return false;
        }

        // If leading or not required to follow suit, any card is valid
        if ($leadCard === null || !$mustFollowSuit) {
            return true;
        }

        // Must follow suit if possible
        $hasLeadSuit = false;
        foreach ($hand as $handCard) {
            if ($handCard['suit'] === $leadCard['suit']) {
                $hasLeadSuit = true;
                break;
            }
        }

        // If has lead suit, must play it
        if ($hasLeadSuit) {
            return $card['suit'] === $leadCard['suit'];
        }

        // Doesn't have lead suit, can play anything
        return true;
    }

    /**
     * Draw cards from stock after a trick.
     * Winner draws first, then loser.
     * 
     * @param array $stock Current stock
     * @return array ['winner_card' => card|null, 'loser_card' => card|null, 'stock' => remaining]
     */
    public static function drawFromStock(array $stock): array
    {
        $winnerCard = null;
        $loserCard = null;

        if (count($stock) > 0) {
            $winnerCard = array_shift($stock);
        }
        if (count($stock) > 0) {
            $loserCard = array_shift($stock);
        }

        return [
            'winner_card' => $winnerCard,
            'loser_card' => $loserCard,
            'stock' => $stock,
        ];
    }

    /**
     * Check if the game has ended (all cards played).
     */
    public static function isGameOver(array $player1Hand, array $player2Hand): bool
    {
        return count($player1Hand) === 0 && count($player2Hand) === 0;
    }

    /**
     * Check if we're in the final phase (stock is empty).
     */
    public static function isInFinalPhase(array $stock): bool
    {
        return count($stock) === 0;
    }
}
