<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @return array{url: string, token: string} */
    private function authorizeAccount(User $admin, ?User $account = null): array
    {
        $response = $this->actingAs($admin)->post(route('users.confirm.store', [
            'action' => $account ? 'edit' : 'create', 'user' => $account?->id,
        ]), ['current_password' => 'password'])->assertRedirect();
        $url = $response->headers->get('Location');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        return ['url' => $url, 'token' => $query['access']];
    }

    #[DataProvider('accountEndpoints')]
    public function test_staff_management_requires_login(string $method, string $action, array $parameters): void
    {
        $this->{$method}(route('users.'.$action, $parameters))->assertRedirectToRoute('login');
    }

    public static function accountEndpoints(): array
    {
        return [
            'list' => ['get', 'index', []], 'create' => ['get', 'create', []],
            'store' => ['post', 'store', []], 'edit' => ['get', 'edit', ['user' => 1]],
            'update' => ['put', 'update', ['user' => 1]],
        ];
    }

    #[DataProvider('deniedEndpoints')]
    public function test_non_admins_cannot_manage_staff(string $role, string $method, string $action): void
    {
        $user = User::factory()->make(['role' => $role]);
        $account = User::factory()->create(['role' => 'pending']);

        $this->actingAs($user)->{$method}(route('users.'.$action, $account), [
            'name' => 'Changed', 'email' => 'changed@example.com', 'role' => 'admin',
            'password' => 'newpassword123', 'password_confirmation' => 'newpassword123',
        ])->assertForbidden();

        $this->assertSame('pending', $account->fresh()->role);
        $this->assertDatabaseCount('users', 1);
        $this->assertFalse(Gate::forUser($user)->allows('manage-users'));
    }

    public static function deniedEndpoints(): array
    {
        $cases = [];
        foreach (['emergency', 'health', 'finance', 'pending', 'unknown'] as $role) {
            foreach (['index' => 'get', 'create' => 'get', 'store' => 'post', 'edit' => 'get', 'update' => 'put'] as $action => $method) {
                $cases[$role.' '.$action] = [$role, $method, $action];
            }
        }

        return $cases;
    }

    public function test_admins_can_open_the_account_form_with_pending_access_selected(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $access = $this->authorizeAccount($user);
        $this->get($access['url'])
            ->assertOk()->assertSeeText('Create staff account')
            ->assertSee('value="pending" selected', false);
    }

    public function test_admins_can_create_an_account_with_a_hashed_password_and_assigned_role(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $access = $this->authorizeAccount($admin, null);
        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Health Staff', 'email' => 'health@example.com', 'role' => 'health',
            'password' => 'staffpassword123', 'password_confirmation' => 'staffpassword123', 'access_token' => $access['token'],
            'id' => 9999, 'email_verified_at' => '2020-01-01',
        ])->assertRedirectToRoute('users.index')
            ->assertSessionHas('success', 'Staff account created successfully.');

        $account = User::query()->where('email', 'health@example.com')->sole();
        $this->assertSame('health', $account->role);
        $this->assertTrue(Hash::check('staffpassword123', $account->password));
        $this->assertNotSame(9999, $account->id);
        $this->assertNull($account->email_verified_at);
        $this->assertDatabaseCount('users', 2);
    }

    #[DataProvider('invalidAccounts')]
    public function test_invalid_accounts_are_rejected(string $field, mixed $value, string $error): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $access = $this->authorizeAccount($admin, null);
        $this->actingAs($admin)->from($access['url'])->post(route('users.store'), [
            'name' => 'Staff', 'email' => 'staff@example.com', 'role' => 'health',
            'password' => 'password123', 'password_confirmation' => 'password123', 'access_token' => $access['token'],
            $field => $value,
        ])->assertRedirect($access['url'])->assertSessionHasErrors($error);

        $this->assertDatabaseCount('users', 1);
    }

    public static function invalidAccounts(): array
    {
        return [
            'name required' => ['name', '', 'name'],
            'email required' => ['email', '', 'email'],
            'email invalid' => ['email', 'not-an-email', 'email'],
            'name length' => ['name', str_repeat('a', 256), 'name'],
            'role required' => ['role', '', 'role'],
            'role invalid' => ['role', 'superadmin', 'role'],
            'password required' => ['password', '', 'password'],
            'password weak' => ['password', 'short', 'password'],
            'password confirmation mismatch' => ['password_confirmation', 'different', 'password'],
        ];
    }

    public function test_duplicate_email_addresses_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['email' => 'existing@example.com']);

        $access = $this->authorizeAccount($admin, null);
        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Duplicate', 'email' => 'existing@example.com', 'role' => 'pending',
            'password' => 'password123', 'password_confirmation' => 'password123', 'access_token' => $access['token'],
        ])->assertSessionHasErrors(['email' => 'The email has already been taken.']);

        $this->assertDatabaseCount('users', 2);
    }

    public function test_an_admin_can_open_an_existing_staff_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'health']);

        $access = $this->authorizeAccount($admin, $staff);
        $this->get($access['url'])
            ->assertOk()->assertSee('value="'.$staff->email.'"', false)
            ->assertDontSee($staff->password, false);
    }

    public function test_admins_can_update_details_and_roles_without_changing_the_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'health']);
        $hash = $staff->password;

        $access = $this->authorizeAccount($admin, $staff);
        $this->actingAs($admin)->put(route('users.update', $staff), [
            'name' => 'Emergency Staff', 'email' => $staff->email, 'role' => 'emergency',
            'password' => '', 'password_confirmation' => '', 'access_token' => $access['token'],
        ])->assertRedirectToRoute('users.index');

        $updated = $staff->fresh();
        $this->assertSame('Emergency Staff', $updated->name);
        $this->assertSame('emergency', $updated->role);
        $this->assertSame($hash, $updated->password);
    }

    public function test_changing_passwords_hashes_the_value_and_rotates_the_remember_token(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'health']);
        $token = $staff->remember_token;

        $access = $this->authorizeAccount($admin, $staff);
        $this->actingAs($admin)->put(route('users.update', $staff), [
            'name' => $staff->name, 'email' => $staff->email, 'role' => 'health',
            'password' => 'updatedpassword123', 'password_confirmation' => 'updatedpassword123', 'access_token' => $access['token'],
        ])->assertRedirectToRoute('users.index');

        $this->assertTrue(Hash::check('updatedpassword123', $staff->fresh()->password));
        $this->assertNotSame($token, $staff->fresh()->remember_token);
    }

    public function test_admins_cannot_remove_their_own_administrator_role(): void
    {
        $admin = User::factory()->create(['name' => 'Administrator', 'role' => 'admin']);

        $access = $this->authorizeAccount($admin, $admin);
        $this->actingAs($admin)->from($access['url'])->put(route('users.update', $admin), [
            'name' => 'Changed', 'email' => $admin->email, 'role' => 'pending', 'access_token' => $access['token'],
        ])->assertRedirect($access['url'])
            ->assertSessionHasErrors(['role' => 'You cannot change your own administrator role.']);

        $this->assertSame('admin', $admin->fresh()->role);
        $this->assertSame('Administrator', $admin->fresh()->name);
    }

    public function test_admins_can_remove_another_administrators_access(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $other = User::factory()->create(['role' => 'admin']);

        $access = $this->authorizeAccount($admin, $other);
        $this->actingAs($admin)->put(route('users.update', $other), [
            'name' => $other->name, 'email' => $other->email, 'role' => 'pending', 'access_token' => $access['token'],
        ])->assertRedirectToRoute('users.index');

        $this->assertSame('pending', $other->fresh()->role);
        $this->assertSame(1, User::query()->where('role', 'admin')->count());
        $this->assertFalse(Gate::forUser($other->fresh())->allows('view-residents'));
    }

    #[DataProvider('writeActions')]
    public function test_writes_recheck_the_administrators_current_role(string $method, string $action): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'health']);
        $access = $this->authorizeAccount($admin, $action === 'update' ? $staff : null);
        User::query()->whereKey($admin->id)->update(['role' => 'pending']);

        $this->actingAs($admin)->{$method}(route('users.'.$action, $staff), [
            'name' => 'Changed', 'email' => 'new@example.com', 'role' => 'admin',
            'password' => 'password123', 'password_confirmation' => 'password123', 'access_token' => $access['token'],
        ])->assertForbidden();

        $this->assertSame('health', $staff->fresh()->role);
        $this->assertDatabaseCount('users', 2);
    }

    public static function writeActions(): array
    {
        return ['create account' => ['post', 'store'], 'update account' => ['put', 'update']];
    }

    public function test_search_and_role_filters_are_combined_and_paginated(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->count(11)->create(['name' => 'Searchable Member', 'role' => 'health']);
        User::factory()->create(['name' => 'Searchable Member', 'role' => 'finance']);

        $this->actingAs($admin)->get(route('users.index', ['q' => 'Searchable', 'role' => 'health']))
            ->assertOk()->assertSeeText('11 accounts found')
            ->assertViewHas('users', fn ($users): bool => $users->count() === 10)
            ->assertSee('q=Searchable&amp;role=health&amp;page=2', false);
    }

    public function test_passwords_are_not_redisplayed_after_validation_errors(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $access = $this->authorizeAccount($admin, null);
        $this->actingAs($admin)->followingRedirects()->from($access['url'])
            ->post(route('users.store'), [
                'name' => 'Staff', 'email' => 'invalid', 'role' => 'health',
                'password' => 'secretpassword123', 'password_confirmation' => 'secretpassword123', 'access_token' => $access['token'],
            ])->assertOk()->assertSeeText('Please check the highlighted fields and try again.')
            ->assertDontSee('secretpassword123', false);
    }

    public function test_account_names_are_escaped_in_the_list(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $name = '<script>alert(1)</script>';
        User::factory()->create(['name' => $name]);

        $this->actingAs($admin)->get(route('users.index'))
            ->assertOk()->assertSee($name)->assertDontSee($name, false);
    }

    public function test_admins_receive_a_user_management_navigation_link(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('home'))
            ->assertOk()->assertSee('href="'.route('users.index').'"', false);
    }

    public function test_pending_accounts_receive_no_management_links(): void
    {
        $staff = User::factory()->create(['role' => 'pending']);

        $this->actingAs($staff)->get(route('home'))
            ->assertOk()->assertDontSee('href="'.route('users.index').'"', false)
            ->assertSeeText('Your staff access is pending.');
    }
}
