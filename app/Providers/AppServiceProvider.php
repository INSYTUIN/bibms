<?php

namespace App\Providers;

use App\Models\User;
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
        Gate::define('view-announcements', fn (User $user): bool => $user->can('view-activities'));

        Gate::define('manage-activities', fn (User $user): bool => $user->role === 'admin');
        Gate::define('view-activities', fn (User $user): bool => $user->canAny([
            'access-emergency', 'access-health', 'access-finance', 'access-portal',
        ]));

        Gate::define('access-portal', fn (User $user): bool => $user->role === 'resident' && $user->resident_id !== null);

        Gate::define('view-reports', fn (User $user): bool => $user->canAny([
            'view-households', 'view-residents', 'access-emergency', 'access-health', 'access-finance',
        ]));
        Gate::define('manage-users', fn (User $user): bool => $user->role === 'admin');

        foreach (['emergency', 'health', 'finance'] as $module) {
            Gate::define(
                "access-{$module}",
                fn (User $user): bool => in_array($user->role, ['admin', $module], true)
            );
        }

        Gate::define('view-households', fn (User $user): bool => in_array($user->role, ['admin', 'emergency', 'health'], true)
        );

        Gate::define('manage-households', fn (User $user): bool => $user->role === 'admin'
        );

        Gate::define('view-residents', fn (User $user): bool => in_array($user->role, ['admin', 'emergency', 'health'], true)
        );

        Gate::define('manage-residents', fn (User $user): bool => $user->role === 'admin'
        );
    }
}
