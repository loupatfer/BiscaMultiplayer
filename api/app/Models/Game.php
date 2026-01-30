<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Game extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'type',
        'player1_user_id',
        'player2_user_id',
        'is_draw',
        'winner_user_id',
        'loser_user_id',
        'match_id',
        'status',
        'began_at',
        'ended_at',
        'total_time',
        'player1_points',
        'player2_points',
        'custom',
    ];

    protected $casts = [
        'began_at' => 'datetime',
        'ended_at' => 'datetime',
        'is_draw' => 'boolean',
        'custom' => 'array',
    ];

    /**
     * Get player 1.
     */
    public function player1()
    {
        return $this->belongsTo(User::class, 'player1_user_id');
    }

    /**
     * Get player 2.
     */
    public function player2()
    {
        return $this->belongsTo(User::class, 'player2_user_id');
    }

    /**
     * Get the winner.
     */
    public function winner()
    {
        return $this->belongsTo(User::class, 'winner_user_id');
    }

    /**
     * Get the loser.
     */
    public function loser()
    {
        return $this->belongsTo(User::class, 'loser_user_id');
    }

    /**
     * Get the match this game belongs to (if any).
     */
    public function match()
    {
        return $this->belongsTo(GameMatch::class, 'match_id');
    }

    /**
     * Get related transactions.
     */
    public function transactions()
    {
        return $this->hasMany(CoinTransaction::class);
    }

    /**
     * Check if this is a single-player game (vs bot).
     */
    public function isSinglePlayer(): bool
    {
        return $this->player2_user_id === null;
    }

    /**
     * Check if game is in progress.
     */
    public function isPlaying(): bool
    {
        return $this->status === 'Playing';
    }

    /**
     * Check if game has ended.
     */
    public function hasEnded(): bool
    {
        return in_array($this->status, ['Ended', 'Interrupted']);
    }
}
