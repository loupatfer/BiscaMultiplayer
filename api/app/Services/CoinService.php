<?php

namespace App\Services;

use App\Models\User;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\CoinTransaction;
use Illuminate\Support\Facades\DB;
use Exception;

/**
 * CoinService - Centralized coin operations for games and matches.
 * 
 * Transaction Types (from seeder):
 * 1 = Bonus
 * 2 = Coin purchase
 * 3 = Game fee (2 coins)
 * 4 = Match stake (0-100 coins)
 * 5 = Game payout (3, 4, or 6 coins)
 * 6 = Match payout (stake × 2 - 1)
 */
class CoinService
{
    // Transaction type IDs
    public const BONUS_TYPE = 1;
    public const COIN_PURCHASE_TYPE = 2;
    public const GAME_FEE_TYPE = 3;
    public const MATCH_STAKE_TYPE = 4;
    public const GAME_PAYOUT_TYPE = 5;
    public const MATCH_PAYOUT_TYPE = 6;

    // Game entry fee
    public const GAME_ENTRY_FEE = 2;

    // Welcome bonus for new users
    public const WELCOME_BONUS = 10;

    // Minimum match stake (3 coins minimum per player)
    public const MIN_MATCH_STAKE = 3;
    public const MAX_MATCH_STAKE = 100;
    
    // Marks needed to win a match
    public const MARKS_TO_WIN = 4;

    // Platform commission (1 coin per match)
    public const MATCH_COMMISSION = 1;

    /**
     * Deduct game entry fee from a user.
     * 
     * @param User $user The user to deduct from
     * @param Game $game The game the fee is for
     * @throws Exception If user has insufficient coins
     */
    public function deductGameFee(User $user, Game $game): void
    {
        if ($user->coins_balance < self::GAME_ENTRY_FEE) {
            throw new Exception('Insufficient coins. You need ' . self::GAME_ENTRY_FEE . ' coins to play.');
        }

        DB::transaction(function () use ($user, $game) {
            CoinTransaction::create([
                'transaction_datetime' => now(),
                'user_id' => $user->id,
                'game_id' => $game->id,
                'coin_transaction_type_id' => self::GAME_FEE_TYPE,
                'coins' => -self::GAME_ENTRY_FEE,
            ]);

            $user->coins_balance -= self::GAME_ENTRY_FEE;
            $user->save();
        });
    }

    /**
     * Refund both players 1 coin each on draw.
     * 
     * @param User $user1 Player 1
     * @param User $user2 Player 2
     * @param Game $game The drawn game
     */
    public function refundDraw(User $user1, User $user2, Game $game): void
    {
        DB::transaction(function () use ($user1, $user2, $game) {
            // Refund 1 coin to each player
            foreach ([$user1, $user2] as $user) {
                CoinTransaction::create([
                    'transaction_datetime' => now(),
                    'user_id' => $user->id,
                    'game_id' => $game->id,
                    'coin_transaction_type_id' => self::GAME_PAYOUT_TYPE,
                    'coins' => 1, // Refund 1 coin on draw
                ]);

                $user->coins_balance += 1;
                $user->save();
            }
        });
    }

    /**
     * Calculate payout for a game winner.
     * 
     * @param int $winnerPoints Points scored by the winner (61-120)
     * @return int Payout amount (3, 4, or 6 coins)
     */
    public function calculateGamePayout(int $winnerPoints): int
    {
        if ($winnerPoints >= 120) {
            return 6; // Bandeira
        } elseif ($winnerPoints >= 91) {
            return 4; // Capote
        } else {
            return 3; // Basic win (61-90)
        }
    }

    /**
     * Pay the winner of a standalone game.
     * 
     * @param User $winner The winning player
     * @param Game $game The game
     * @param int $winnerPoints Points scored by winner
     */
    public function payGameWinner(User $winner, Game $game, int $winnerPoints): void
    {
        $payout = $this->calculateGamePayout($winnerPoints);

        DB::transaction(function () use ($winner, $game, $payout) {
            CoinTransaction::create([
                'transaction_datetime' => now(),
                'user_id' => $winner->id,
                'game_id' => $game->id,
                'coin_transaction_type_id' => self::GAME_PAYOUT_TYPE,
                'coins' => $payout,
            ]);

            $winner->coins_balance += $payout;
            $winner->save();
        });
    }

    /**
     * Deduct match stake from a user.
     * 
     * @param User $user The user to deduct from
     * @param GameMatch $match The match
     * @throws Exception If user has insufficient coins or stake is invalid
     */
    public function deductMatchStake(User $user, GameMatch $match): void
    {
        $stake = $match->stake;

        if ($stake < self::MIN_MATCH_STAKE || $stake > self::MAX_MATCH_STAKE) {
            throw new Exception('Invalid stake. Must be between ' . self::MIN_MATCH_STAKE . ' and ' . self::MAX_MATCH_STAKE . ' coins.');
        }

        if ($user->coins_balance < $stake) {
            throw new Exception('Insufficient coins. You need ' . $stake . ' coins for this match.');
        }

        // Only deduct if stake > 0
        if ($stake > 0) {
            DB::transaction(function () use ($user, $match, $stake) {
                CoinTransaction::create([
                    'transaction_datetime' => now(),
                    'user_id' => $user->id,
                    'match_id' => $match->id,
                    'coin_transaction_type_id' => self::MATCH_STAKE_TYPE,
                    'coins' => -$stake,
                ]);

                $user->coins_balance -= $stake;
                $user->save();
            });
        }
    }

    /**
     * Calculate match payout for winner.
     * Payout = stake × 2 - 1 (1 coin commission to platform)
     * 
     * @param int $stake The match stake
     * @return int Payout amount
     */
    public function calculateMatchPayout(int $stake): int
    {
        if ($stake === 0) {
            return 0; // No payout for free matches
        }
        return ($stake * 2) - self::MATCH_COMMISSION;
    }

    /**
     * Pay the winner of a match.
     * 
     * @param User $winner The winning player
     * @param GameMatch $match The match
     */
    public function payMatchWinner(User $winner, GameMatch $match): void
    {
        $payout = $this->calculateMatchPayout($match->stake);

        // Only pay if there's a payout
        if ($payout > 0) {
            DB::transaction(function () use ($winner, $match, $payout) {
                CoinTransaction::create([
                    'transaction_datetime' => now(),
                    'user_id' => $winner->id,
                    'match_id' => $match->id,
                    'coin_transaction_type_id' => self::MATCH_PAYOUT_TYPE,
                    'coins' => $payout,
                ]);

                $winner->coins_balance += $payout;
                $winner->save();
            });
        }
    }

    /**
     * Give welcome bonus to a new user.
     * 
     * @param User $user The new user
     */
    public function giveWelcomeBonus(User $user): void
    {
        DB::transaction(function () use ($user) {
            CoinTransaction::create([
                'transaction_datetime' => now(),
                'user_id' => $user->id,
                'coin_transaction_type_id' => self::BONUS_TYPE,
                'coins' => self::WELCOME_BONUS,
            ]);

            $user->coins_balance += self::WELCOME_BONUS;
            $user->save();
        });
    }

    /**
     * Handle resignation/timeout forfeit.
     * All cards (stock + both hands) go to opponent for scoring.
     * 
     * @param User $winner The player who wins by forfeit
     * @param User $loser The player who resigned/timed out
     * @param Game $game The game
     * @param int $totalPoints Total points being awarded (all 120)
     */
    public function handleForfeit(User $winner, User $loser, Game $game, int $totalPoints = 120): void
    {
        // Winner gets payout based on maximum possible points
        $this->payGameWinner($winner, $game, $totalPoints);
    }

    /**
     * Check if a user can afford to play a game.
     * 
     * @param User $user The user
     * @return bool True if user has enough coins
     */
    public function canAffordGame(User $user): bool
    {
        return $user->coins_balance >= self::GAME_ENTRY_FEE;
    }

    /**
     * Check if a user can afford a match stake.
     * 
     * @param User $user The user
     * @param int $stake The stake amount
     * @return bool True if user has enough coins
     */
    public function canAffordMatchStake(User $user, int $stake): bool
    {
        return $user->coins_balance >= $stake;
    }
}
