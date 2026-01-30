<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CoinTransactionType extends Model
{
    use SoftDeletes;

    public $timestamps = false;

    protected $fillable = [
        'name',
        'type',
        'custom',
    ];

    protected $casts = [
        'custom' => 'array',
    ];

    /**
     * Get all transactions of this type.
     */
    public function transactions()
    {
        return $this->hasMany(CoinTransaction::class);
    }

    /**
     * Check if this is a credit type.
     */
    public function isCredit(): bool
    {
        return $this->type === 'C';
    }

    /**
     * Check if this is a debit type.
     */
    public function isDebit(): bool
    {
        return $this->type === 'D';
    }
}
