<?php

namespace App\Services;

/**
 * BotPlayer - Simple AI for playing Bisca.
 * 
 * Strategy:
 * - When playing second: try to win if possible, else play lowest card
 * - When playing first: play lowest non-trump card
 */
class BotPlayer
{
    /**
     * Choose a card to play.
     * 
     * @param array $hand Bot's hand
     * @param array|null $leadCard Card led in this trick (null if leading)
     * @param string $trumpSuit The trump suit
     * @param bool $mustFollowSuit Whether must follow suit (final phase)
     * @return array The card to play
     */
    public static function chooseCard(array $hand, ?array $leadCard, string $trumpSuit, bool $mustFollowSuit): array
    {
        if ($leadCard === null) {
            // Bot is leading - play lowest non-trump
            return self::chooseLowestCard($hand, $trumpSuit);
        }
        
        // Bot is playing second
        $playableCards = self::getPlayableCards($hand, $leadCard, $mustFollowSuit);
        
        // Try to find a card that wins
        $winningCard = self::findWinningCard($playableCards, $leadCard, $trumpSuit);
        
        if ($winningCard !== null) {
            return $winningCard;
        }
        
        // Can't win, play lowest value card
        return self::getLowestValueCard($playableCards);
    }

    /**
     * Get all cards that can be legally played.
     */
    private static function getPlayableCards(array $hand, array $leadCard, bool $mustFollowSuit): array
    {
        if (!$mustFollowSuit) {
            return $hand;
        }
        
        // Check if we have cards of the lead suit
        $suitCards = array_filter($hand, fn($card) => $card['suit'] === $leadCard['suit']);
        
        if (count($suitCards) > 0) {
            return array_values($suitCards);
        }
        
        // Don't have lead suit, can play anything
        return $hand;
    }

    /**
     * Find a card that would win against the lead card.
     */
    private static function findWinningCard(array $cards, array $leadCard, string $trumpSuit): ?array
    {
        $winningCards = [];
        
        foreach ($cards as $card) {
            $winner = BiscaEngine::resolveTrick($leadCard, $card, $trumpSuit);
            if ($winner === 2) {
                $winningCards[] = $card;
            }
        }
        
        if (count($winningCards) === 0) {
            return null;
        }
        
        // Return the lowest value winning card (don't waste high cards)
        return self::getLowestValueCard($winningCards);
    }

    /**
     * Get the lowest value card from a set.
     */
    private static function getLowestValueCard(array $cards): array
    {
        usort($cards, function ($a, $b) {
            $pointsA = BiscaEngine::getCardPoints($a);
            $pointsB = BiscaEngine::getCardPoints($b);
            
            if ($pointsA !== $pointsB) {
                return $pointsA - $pointsB;
            }
            
            // Same points, compare strength
            return BiscaEngine::getCardStrength($a) - BiscaEngine::getCardStrength($b);
        });
        
        return $cards[0];
    }

    /**
     * Choose the lowest non-trump card (for leading).
     */
    private static function chooseLowestCard(array $hand, string $trumpSuit): array
    {
        // Prefer non-trump cards
        $nonTrumps = array_filter($hand, fn($card) => $card['suit'] !== $trumpSuit);
        
        if (count($nonTrumps) > 0) {
            return self::getLowestValueCard(array_values($nonTrumps));
        }
        
        // Only have trumps, play lowest
        return self::getLowestValueCard($hand);
    }
}
