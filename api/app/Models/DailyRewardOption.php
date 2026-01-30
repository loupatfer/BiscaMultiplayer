<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DailyRewardOption extends Model
{
    use HasFactory;

    protected $table = 'daily_reward_options';

    protected $fillable = [
        'label',
        'value',
        'probability',
        'color'
    ];
}
