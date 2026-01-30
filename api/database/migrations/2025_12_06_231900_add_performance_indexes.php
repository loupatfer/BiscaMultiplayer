<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Performance optimization indexes for frequently queried columns.
 * 
 * Covers:
 * - Status-based queries (pending games/matches in lobby)
 * - Player-based queries (game/match history)
 * - Date-based ordering (recent games/transactions)
 */
return new class extends Migration
{
    public function up(): void
    {
        // Games table indexes
        Schema::table('games', function (Blueprint $table) {
            // For lobby listing: WHERE status = 'Pending' AND player2_user_id IS NULL
            $table->index(['status', 'player2_user_id'], 'games_pending_idx');
            
            // For game history: WHERE player1_user_id = ? OR player2_user_id = ?
            $table->index('player1_user_id', 'games_player1_idx');
            $table->index('player2_user_id', 'games_player2_idx');
            
            // For ordering by date
            $table->index('began_at', 'games_began_at_idx');
            $table->index('ended_at', 'games_ended_at_idx');
            
            // Compound index for common query: status + began_at
            $table->index(['status', 'began_at'], 'games_status_began_idx');
        });

        // Matches table indexes
        Schema::table('matches', function (Blueprint $table) {
            // For lobby listing
            $table->index(['status', 'player2_user_id'], 'matches_pending_idx');
            
            // For match history
            $table->index('player1_user_id', 'matches_player1_idx');
            $table->index('player2_user_id', 'matches_player2_idx');
            
            // For ordering by date
            $table->index('began_at', 'matches_began_at_idx');
            $table->index('ended_at', 'matches_ended_at_idx');
            
            // Compound for admin queries: status + date
            $table->index(['status', 'began_at'], 'matches_status_began_idx');
        });

        // Coin transactions indexes
        Schema::table('coin_transactions', function (Blueprint $table) {
            // For user transaction history: WHERE user_id = ? ORDER BY transaction_datetime DESC
            $table->index(['user_id', 'transaction_datetime'], 'transactions_user_date_idx');
            
            // For filtering by type
            $table->index('coin_transaction_type_id', 'transactions_type_idx');
        });

        // Coin purchases indexes
        Schema::table('coin_purchases', function (Blueprint $table) {
            // For user purchase history
            $table->index(['user_id', 'purchase_datetime'], 'purchases_user_date_idx');
        });

        // Users table indexes (if not already indexed)
        Schema::table('users', function (Blueprint $table) {
            // For admin user listing by type
            $table->index('type', 'users_type_idx');
            
            // For blocked user queries
            $table->index('blocked', 'users_blocked_idx');
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropIndex('games_pending_idx');
            $table->dropIndex('games_player1_idx');
            $table->dropIndex('games_player2_idx');
            $table->dropIndex('games_began_at_idx');
            $table->dropIndex('games_ended_at_idx');
            $table->dropIndex('games_status_began_idx');
        });

        Schema::table('matches', function (Blueprint $table) {
            $table->dropIndex('matches_pending_idx');
            $table->dropIndex('matches_player1_idx');
            $table->dropIndex('matches_player2_idx');
            $table->dropIndex('matches_began_at_idx');
            $table->dropIndex('matches_ended_at_idx');
            $table->dropIndex('matches_status_began_idx');
        });

        Schema::table('coin_transactions', function (Blueprint $table) {
            $table->dropIndex('transactions_user_date_idx');
            $table->dropIndex('transactions_type_idx');
        });

        Schema::table('coin_purchases', function (Blueprint $table) {
            $table->dropIndex('purchases_user_date_idx');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_type_idx');
            $table->dropIndex('users_blocked_idx');
        });
    }
};
