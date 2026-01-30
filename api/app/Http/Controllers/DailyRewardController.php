<?php

namespace App\Http\Controllers;

use App\Models\DailyRewardOption;
use App\Models\CoinTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DailyRewardController extends Controller
{
    public function getOptions()
    {
        return response()->json(DailyRewardOption::all());
    }

    public function spin(Request $request)
    {
        $user = $request->user();

        if (!$user->isPlayer()) {
            return response()->json(['message' => 'Only players can claim daily rewards.'], 403);
        }

        if ($user->last_daily_reward_at && $user->last_daily_reward_at->gt(now()->subDay())) {
            $nextAvailable = $user->last_daily_reward_at->addDay();
            return response()->json([
                'message' => 'Reward already claimed.',
                'next_available' => $nextAvailable->toDateTimeString(),
                'wait_time' => now()->diffForHumans($nextAvailable, true)
            ], 403);
        }

        $options = DailyRewardOption::all();
        $winner = $this->calculateWeightedWinner($options);

        DB::transaction(function () use ($user, $winner) {
            CoinTransaction::create([
                'transaction_datetime' => now(),
                'user_id' => $user->id,
                'coin_transaction_type_id' => 7,
                'coins' => $winner->value,
            ]);

            $user->coins_balance += $winner->value;
            $user->last_daily_reward_at = now();
            $user->save();
        });

        return response()->json([
            'prize' => $winner,
            'new_balance' => $user->coins_balance,
            'message' => "You won {$winner->label}!"
        ]);
    }

    private function calculateWeightedWinner($options)
    {
        $totalWeight = $options->sum('probability');
        $random = rand(1, $totalWeight);
        $currentWeight = 0;

        foreach ($options as $option) {
            $currentWeight += $option->probability;
            if ($random <= $currentWeight) {
                return $option;
            }
        }

        return $options->first();
    }
}
