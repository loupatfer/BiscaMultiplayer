<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DailyRewardOptionsSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->line("Creating Daily Reward Options.");

        DB::table('daily_reward_options')->insert([
            [
                'label' => '5 Coins',
                'value' => 5,
                'probability' => 60,
                'color' => '#fbbf24',
                'created_at' => now(), 'updated_at' => now()
            ],
            [
                'label' => '10 Coins',
                'value' => 10,
                'probability' => 20,
                'color' => '#f59e0b',
                'created_at' => now(), 'updated_at' => now()
            ],
            [
                'label' => '20 Coins',
                'value' => 20,
                'probability' => 10,
                'color' => '#ea580c',
                'created_at' => now(), 'updated_at' => now()
            ],
            [
                'label' => '50 Coins',
                'value' => 50,
                'probability' => 7,
                'color' => '#dc2626',
                'created_at' => now(), 'updated_at' => now()
            ],
            [
                'label' => 'JACKPOT',
                'value' => 500,
                'probability' => 3,
                'color' => '#7c3aed',
                'created_at' => now(), 'updated_at' => now()
            ],
        ]);

        $this->command->line("Daily Reward Options Created Successfully.");
    }
}
