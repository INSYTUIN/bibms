<?php

namespace Tests\Feature;

use App\Models\Purok;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[DataProvider('rolePermissions')]
    public function test_the_roles_have_the_expected_module_and_household_permissions(string $role, array $expected): void
    {
        $user = User::factory()->make(['role' => $role]);

        foreach ($expected as $ability => $allowed) {
            $this->assertSame($allowed, Gate::forUser($user)->allows($ability), $role.': '.$ability);
        }
    }

    public static function rolePermissions(): array
    {
        return [
            'administrator' => ['admin', ['access-emergency' => true, 'access-health' => true, 'access-finance' => true, 'view-households' => true, 'manage-households' => true]],
            'emergency' => ['emergency', ['access-emergency' => true, 'access-health' => false, 'access-finance' => false, 'view-households' => true, 'manage-households' => false]],
            'health' => ['health', ['access-emergency' => false, 'access-health' => true, 'access-finance' => false, 'view-households' => true, 'manage-households' => false]],
            'finance' => ['finance', ['access-emergency' => false, 'access-health' => false, 'access-finance' => true, 'view-households' => false, 'manage-households' => false]],
            'pending' => ['pending', ['access-emergency' => false, 'access-health' => false, 'access-finance' => false, 'view-households' => false, 'manage-households' => false]],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admins_cannot_open_household_creation(string $role): void
    {
        $user = User::factory()->make(['role' => $role]);

        $this->actingAs($user)->get(route('households.create'))->assertForbidden();
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admins_cannot_save_households(string $role): void
    {
        $user = User::factory()->make(['role' => $role]);

        $this->actingAs($user)->post(route('households.store'), [
            'household_no' => 'HH-0001', 'purok_id' => Purok::factory()->create(['name' => 'Purok 1'])->id, 'survey_date' => '2026-01-15',
        ])->assertForbidden();

        $this->assertDatabaseCount('households', 0);
    }

    public static function nonAdminRoles(): array
    {
        return [
            'emergency' => ['emergency'],
            'health' => ['health'],
            'finance' => ['finance'],
            'pending' => ['pending'],
        ];
    }

    #[DataProvider('householdReaders')]
    public function test_permitted_staff_can_view_the_household_register(string $role): void
    {
        $user = User::factory()->make(['role' => $role]);

        $this->actingAs($user)->get(route('households.index'))
            ->assertOk()
            ->assertDontSee('href="'.route('households.create').'"', false);
    }

    public static function householdReaders(): array
    {
        return ['emergency' => ['emergency'], 'health' => ['health']];
    }

    #[DataProvider('restrictedReaders')]
    public function test_unpermitted_roles_cannot_view_the_household_register(string $role): void
    {
        $user = User::factory()->make(['role' => $role]);

        $this->actingAs($user)->get(route('households.index'))->assertForbidden();
    }

    public static function restrictedReaders(): array
    {
        return ['finance' => ['finance'], 'pending' => ['pending']];
    }

    public function test_module_routes_enforce_permissions(): void
    {
        $user = User::factory()->make(['role' => 'finance']);

        $this->actingAs($user)->get(route('health.index'))->assertForbidden();
    }

    #[DataProvider('guestHouseholdRequests')]
    public function test_household_routes_require_login(string $method, string $route): void
    {
        $this->{$method}(route($route))->assertRedirectToRoute('login');
    }

    public static function guestHouseholdRequests(): array
    {
        return [
            'register' => ['get', 'households.index'],
            'create' => ['get', 'households.create'],
            'save' => ['post', 'households.store'],
        ];
    }

    #[DataProvider('registrationMethods')]
    public function test_public_registration_is_disabled(string $method): void
    {
        $this->{$method}('/register')->assertNotFound();
    }

    public static function registrationMethods(): array
    {
        return ['form' => ['get'], 'submission' => ['post']];
    }

    public function test_staff_can_log_in_and_reach_the_dashboard(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirectToRoute('home');

        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_ends_the_authenticated_session(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $this->actingAs($user)->post(route('logout'))->assertRedirect('/');

        $this->assertGuest();
    }
}
