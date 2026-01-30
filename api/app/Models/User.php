<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasApiTokens, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'nickname',
        'password',
        'type',
        'blocked',
        // DB column is `coins_balance` (migration)
        'coins_balance',
        // DB column for avatar filename
        'photo_avatar_filename',
        'last_daily_reward_at',
        'custom',
    ];

    // Append convenient attributes for API responses (e.g. `photo_url` & `coins`)
    protected $appends = ['photo_url', 'coins'];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'blocked' => 'boolean',
            'custom' => 'json',
            'last_daily_reward_at' => 'datetime',
        ];
    }

    // Accessor to expose `coins` as alias for `coins_balance`
    public function getCoinsAttribute()
    {
        return $this->attributes['coins_balance'] ?? 0;
    }

    // Accessor to build a full photo URL from the stored filename
    public function getPhotoUrlAttribute()
    {
        if (!empty($this->attributes['photo_avatar_filename'])) {
            return asset('storage/photos_avatars/' . $this->attributes['photo_avatar_filename']);
        }
        return null;
    }

    public function isAdmin(): bool
    {
        return $this->type === 'A';
    }

    public function isPlayer(): bool
    {
        return $this->type === 'P';
    }

    protected static function booted()
    {
        static::creating(function (User $user) {
            if ($user->isAdmin()) {
                $user->coins_balance = 0;
            }
        });
    }

    // Relationships
    // Falta adicionar as dos matches/games se necessario
    public function coinTransactions()
    {
        return $this->hasMany(CoinTransaction::class, 'user_id');
    }

    public function coinPurchases()
    {
        return $this->hasMany(CoinPurchase::class, 'user_id');
    }
}
