<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GameMatch extends Model
{
    protected $table = 'matches';
    
    public $timestamps = false;

    protected $fillable = [
        'type',
        'player1_user_id',
        'player2_user_id',
        'winner_user_id',
        'loser_user_id',
        'status',
        'stake',
        'began_at',
        'ended_at',
        'total_time',
        'player1_marks',
        'player2_marks',
        'player1_points',
        'player2_points',
        'custom',
    ];

    protected $casts = [
        'began_at' => 'datetime',
        'ended_at' => 'datetime',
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
     * Get all games in this match.
     */
    public function games()
    {
        return $this->hasMany(Game::class, 'match_id');
    }

    /**
     * Get related transactions.
     */
    public function transactions()
    {
        return $this->hasMany(CoinTransaction::class, 'match_id');
    }

    /**
     * Check if match is complete (someone has 4 marks).
     */
    public function isComplete(): bool
    {
        return ($this->player1_marks ?? 0) >= 4 || ($this->player2_marks ?? 0) >= 4;
    }

    /**
     * Check if match is in progress.
     */
    public function isPlaying(): bool
    {
        return $this->status === 'Playing';
    }
}
