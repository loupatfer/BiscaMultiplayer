<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Password::defaults(function () {
            return Password::min(8)      // 8 caracteres mínimos
                ->letters()               // Exige pelo menos uma letra
                ->mixedCase()             // Exige pelo menos 1 maiúscula/minúscula
                ->numbers();               // Exige pelo menos um número
        });

        Gate::define('admin-only', function (User $user) {
            return $user->type === 'A';
        });

        Gate::define('player-only', function (User $user) {
            return $user->type === 'P';
        });
    }
}
