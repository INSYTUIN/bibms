<?php

namespace App\Providers;

use App\Messaging;
use App\Models\Announcement;
use App\Models\Conversation;
use App\Models\EmergencyIncidentUpdate;
use App\Models\HealthAppointmentUpdate;
use App\Models\Message;
use App\Models\MessageBroadcast;
use App\Models\User;
use App\UserNotifications;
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
        Gate::define('access-notifications', fn (User $user): bool => $user->can('access-messages'));

        Announcement::saved(function (Announcement $announcement): void {
            app(UserNotifications::class)->announcement($announcement);
        });
        Conversation::saved(function (Conversation $conversation): void {
            app(UserNotifications::class)->conversation($conversation);
        });
        Message::created(function (Message $message): void {
            app(UserNotifications::class)->message($message);
        });
        EmergencyIncidentUpdate::created(function (EmergencyIncidentUpdate $update): void {
            app(UserNotifications::class)->emergencyReply($update);
        });
        HealthAppointmentUpdate::created(function (HealthAppointmentUpdate $update): void {
            app(UserNotifications::class)->healthReply($update);
        });
        MessageBroadcast::saved(function (MessageBroadcast $broadcast): void {
            app(UserNotifications::class)->broadcast($broadcast);
        });

        Gate::define('access-messages', fn (User $user): bool => app(Messaging::class)->active($user));

        Gate::define('delete-records', fn (User $user): bool => $user->role === 'admin');

        Gate::define('access-imports', fn (User $user): bool => $user->canAny([
            'manage-households', 'manage-residents', 'access-emergency', 'access-health', 'access-finance',
        ]));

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
