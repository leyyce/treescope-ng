<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
        // Implicitly grant "Super Admin" role all Spatie permissions, while letting
        // domain-stateful Winnow lifecycle abilities enforce ownership/state invariants.
        Gate::before(function ($user, $ability) {
            if (in_array($ability, ['withdraw', 'override'], true)) {
                return null;
            }

            return $user->hasRole('Super Admin') ? true : null;
        });
    }
}
