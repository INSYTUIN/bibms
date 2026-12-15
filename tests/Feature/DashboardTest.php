<?php

namespace Tests\Feature;

use App\Models\Purok;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('home'))->assertRedirectToRoute('login');
    }

    #[DataProvider('dashboardRoles')]
    public function test_the_dashboard_shows_only_the_roles_permitted_panels(string $role, array $visible, array $hidden): void
    {
        $user = User::factory()->make(['role' => $role]);

        $response = $this->actingAs($user)->get(route('home'));

        $response->assertOk()
            ->assertSeeText('Barangay overview')
            ->assertSeeText($visible)
            ->assertDontSeeText($hidden);
    }

    public static function dashboardRoles(): array
    {
        return [
            'administrator' => ['admin',
                ['Registered households', 'Health records', 'Allocated budget', 'Upcoming activities', 'All dates and times are in Manila.'],
                ['Your staff access is pending.']],
            'emergency staff' => ['emergency',
                ['Registered households', 'Emergency management', 'Upcoming activities'],
                ['Health records', 'Allocated budget', 'Health services', 'Your staff access is pending.']],
            'health staff' => ['health',
                ['Registered households', 'Health records', 'Community health', 'Upcoming activities'],
                ['Allocated budget', 'Emergency management', 'Your staff access is pending.']],
            'finance staff' => ['finance',
                ['Allocated budget', 'Finance & budget', 'Upcoming activities'],
                ['Registered households', 'Health records', 'Emergency management', 'Your staff access is pending.']],
            'pending staff' => ['pending',
                ['Your staff access is pending.'],
                ['Registered households', 'Health records', 'Allocated budget', 'Upcoming activities']],
            'unrecognized role' => ['unknown',
                ['Your staff access is pending.'],
                ['Registered households', 'Health records', 'Allocated budget', 'Upcoming activities']],
        ];
    }

    public function test_admins_can_navigate_to_household_creation(): void
    {
        $user = User::factory()->make(['role' => 'admin']);

        Purok::factory()->create();
        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('href="'.route('households.create').'"', false);
    }

    #[DataProvider('restrictedNavigationRoles')]
    public function test_staff_do_not_receive_household_creation_links(string $role): void
    {
        $user = User::factory()->make(['role' => $role]);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertDontSee('href="'.route('households.create').'"', false);
    }

    public static function restrictedNavigationRoles(): array
    {
        return [
            'emergency' => ['emergency'],
            'health' => ['health'],
            'finance' => ['finance'],
            'pending' => ['pending'],
        ];
    }

    public function test_the_dashboard_escapes_the_account_name(): void
    {
        $name = '<script>alert(1)</script>';
        $user = User::factory()->make(['name' => $name, 'role' => 'admin']);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee($name)
            ->assertDontSee($name, false);
    }
}
