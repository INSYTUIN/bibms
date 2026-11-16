<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAccountPasswordTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const ADMIN_PASSWORD = 'SignedInAdminPassword!42';

    private const STAFF_PASSWORD = 'StaffAccountPassword!42';

    private const NEW_PASSWORD = 'NewAccountPassword!42';

    /** @return array{admin: User, target: ?User, method: string, confirm: array{action: string, user: ?int}, screen: string, url: string, data: array<string, mixed>} */
    private function accountAction(string $action): array
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => self::ADMIN_PASSWORD, 'name' => 'Current Admin']);
        $target = match ($action) {
            'create' => null,
            'self' => $admin,
            default => User::factory()->create(['role' => 'health', 'password' => self::STAFF_PASSWORD, 'name' => 'Existing Staff']),
        };
        $this->actingAs($admin);

        return [
            'admin' => $admin, 'target' => $target, 'method' => $target ? 'put' : 'post',
            'confirm' => ['action' => $target ? 'edit' : 'create', 'user' => $target?->id],
            'screen' => $target ? route('users.edit', $target) : route('users.create'),
            'url' => $target ? route('users.update', $target) : route('users.store'),
            'data' => [
                'name' => 'Updated Account', 'email' => $target?->email ?? 'new-staff@example.com',
                'role' => $action === 'self' ? 'admin' : 'emergency',
                'password' => $target ? '' : self::NEW_PASSWORD,
                'password_confirmation' => $target ? '' : self::NEW_PASSWORD,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $fixture
     * @return array{url: string, token: string}
     */
    private function unlock(array $fixture, string $password = self::ADMIN_PASSWORD): array
    {
        $response = $this->post(route('users.confirm.store', $fixture['confirm']), ['current_password' => $password])
            ->assertRedirect()->assertSessionHasNoErrors();
        $url = $response->headers->get('Location');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertArrayHasKey('access', $query);

        return ['url' => $url, 'token' => $query['access']];
    }

    #[DataProvider('rejectedPasswords')]
    public function test_missing_or_incorrect_admin_passwords_cannot_open_or_change_accounts(string $action, mixed $password): void
    {
        $fixture = $this->accountAction($action);
        $before = User::query()->count();
        $original = $fixture['target']?->fresh()->getRawOriginal();
        $this->post(route('users.confirm.store', $fixture['confirm']), ['current_password' => $password])
            ->assertSessionHasErrors('current_password');

        $this->get($fixture['screen'])->assertRedirectToRoute('users.confirm', $fixture['confirm']);
        $this->assertDatabaseCount('users', $before);
        if ($fixture['target']) {
            $this->assertSame($original, $fixture['target']->fresh()->getRawOriginal());
        }
    }

    public static function rejectedPasswords(): array
    {
        $cases = [];
        foreach (['create', 'staff', 'self'] as $action) {
            $cases[$action.' missing password'] = [$action, null];
            $cases[$action.' target account password'] = [$action, self::STAFF_PASSWORD];
            $cases[$action.' array password'] = [$action, ['unexpected']];
            $cases[$action.' oversized password'] = [$action, str_repeat('a', 256)];
        }

        return $cases;
    }

    #[DataProvider('actions')]
    public function test_password_confirmation_opens_only_the_requested_form_and_authorizes_one_save(string $action): void
    {
        $fixture = $this->accountAction($action);
        $grant = $this->unlock($fixture);
        $this->get($grant['url'])->assertOk()->assertSee('name="access_token"', false)
            ->assertDontSee('name="current_password"', false);
        $payload = $fixture['data'] + ['access_token' => $grant['token']];
        $this->{$fixture['method']}($fixture['url'], $payload)->assertRedirectToRoute('users.index')->assertSessionHasNoErrors();
        $account = User::query()->where('email', $fixture['data']['email'])->sole();
        $this->assertSame('Updated Account', $account->name);
        $this->assertSame($fixture['data']['role'], $account->role);
        if ($action === 'create') {
            $this->assertTrue(Hash::check(self::NEW_PASSWORD, $account->password));
            $this->assertFalse(Hash::check(self::ADMIN_PASSWORD, $account->password));
        } else {
            $this->assertSame($fixture['target']->password, $account->password);
        }
        $this->{$fixture['method']}($fixture['url'], array_replace($payload, ['name' => 'Replayed Change']))
            ->assertRedirectToRoute('users.confirm', $fixture['confirm']);
        $this->assertDatabaseMissing('users', ['name' => 'Replayed Change']);
        $this->get($grant['url'])->assertRedirectToRoute('users.confirm', $fixture['confirm']);
    }

    public static function actions(): array
    {
        return ['create staff' => ['create'], 'edit staff' => ['staff'], 'edit own admin' => ['self']];
    }

    #[DataProvider('actions')]
    public function test_direct_form_urls_and_direct_submissions_cannot_bypass_the_password_prompt(string $action): void
    {
        $fixture = $this->accountAction($action);
        $response = $this->get($fixture['screen'])->assertRedirectToRoute('users.confirm', $fixture['confirm']);
        $this->get($response->headers->get('Location'))->assertOk()->assertSeeText('Confirm your password')
            ->assertSee('name="current_password"', false)->assertDontSee('name="email"', false)->assertDontSee('name="role"', false);
        $this->{$fixture['method']}($fixture['url'], $fixture['data'] + ['current_password' => self::ADMIN_PASSWORD])
            ->assertRedirectToRoute('users.confirm', $fixture['confirm']);
        $this->assertDatabaseMissing('users', ['name' => 'Updated Account']);
    }

    public function test_changing_your_own_password_requires_the_new_password_for_the_next_edit(): void
    {
        $fixture = $this->accountAction('self');
        $grant = $this->unlock($fixture);
        $payload = array_replace($fixture['data'], ['access_token' => $grant['token'], 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD]);
        $this->put($fixture['url'], $payload)->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $fixture['admin']->fresh()->password));
        $this->post(route('users.confirm.store', $fixture['confirm']), ['current_password' => self::ADMIN_PASSWORD])
            ->assertSessionHasErrors('current_password');
        $grant = $this->unlock($fixture, self::NEW_PASSWORD);
        $this->put($fixture['url'], array_replace($fixture['data'], ['access_token' => $grant['token'], 'name' => 'Second Change']))
            ->assertRedirectToRoute('users.index')->assertSessionHasNoErrors();
        $this->assertSame('Second Change', $fixture['admin']->fresh()->name);
    }

    public function test_password_changes_invalidate_existing_grants_and_confirmation_checks_the_current_hash(): void
    {
        $fixture = $this->accountAction('staff');
        $grant = $this->unlock($fixture);
        User::query()->whereKey($fixture['admin']->id)->update(['password' => Hash::make('RecentlyChangedAdminPassword!42')]);
        $this->get($grant['url'])->assertRedirectToRoute('users.confirm', $fixture['confirm']);
        $this->put($fixture['url'], $fixture['data'] + ['access_token' => $grant['token']])
            ->assertRedirectToRoute('users.confirm', $fixture['confirm']);
        $this->post(route('users.confirm.store', $fixture['confirm']), ['current_password' => self::ADMIN_PASSWORD])
            ->assertSessionHasErrors('current_password');
        $grant = $this->unlock($fixture, 'RecentlyChangedAdminPassword!42');
        $this->put($fixture['url'], $fixture['data'] + ['access_token' => $grant['token']])->assertSessionHasNoErrors();
        $this->assertSame('Updated Account', $fixture['target']->fresh()->name);
    }

    public function test_passwords_are_not_flashed_or_redisplayed_and_form_validation_does_not_consume_access(): void
    {
        $fixture = $this->accountAction('create');
        $this->from(route('users.confirm', $fixture['confirm']))->followingRedirects()
            ->post(route('users.confirm.store', $fixture['confirm']), ['current_password' => 'WrongSensitivePassword'])
            ->assertOk()->assertDontSee('WrongSensitivePassword', false);
        $this->assertArrayNotHasKey('current_password', session()->getOldInput());
        $this->followRedirects = false;
        $grant = $this->unlock($fixture);
        $this->from($grant['url'])->followingRedirects()->post($fixture['url'], array_replace($fixture['data'], [
            'access_token' => $grant['token'], 'email' => 'invalid-email',
        ]))->assertOk()->assertDontSee(self::ADMIN_PASSWORD, false)->assertDontSee(self::NEW_PASSWORD, false);
        foreach (['current_password', 'password', 'password_confirmation'] as $field) {
            $this->assertArrayNotHasKey($field, session()->getOldInput());
        }
        $this->followRedirects = false;
        $this->get($grant['url'])->assertOk();
        $this->post($fixture['url'], $fixture['data'] + ['access_token' => $grant['token']])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('users', 2);
    }

    public function test_repeated_password_guesses_on_the_prompt_are_rate_limited(): void
    {
        $this->freezeTime();
        $fixture = $this->accountAction('create');
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->post(route('users.confirm.store', $fixture['confirm']), ['current_password' => 'incorrect'])->assertSessionHasErrors('current_password');
        }
        $this->post(route('users.confirm.store', $fixture['confirm']), ['current_password' => self::ADMIN_PASSWORD])->assertTooManyRequests();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_grants_expire_and_cannot_be_used_for_another_account_action_admin_or_session(): void
    {
        $fixture = $this->accountAction('staff');
        $other = User::factory()->create(['role' => 'finance']);
        $grant = $this->unlock($fixture);
        $this->get(route('users.edit', ['user' => $other, 'access' => $grant['token']]))
            ->assertRedirectToRoute('users.confirm', ['action' => 'edit', 'user' => $other->id]);
        $this->get(route('users.create', ['access' => $grant['token']]))->assertRedirectToRoute('users.confirm', ['action' => 'create']);
        $this->withSession(['staff_account_session' => 'different-session'])->get($grant['url'])
            ->assertRedirectToRoute('users.confirm', $fixture['confirm']);
        $grant = $this->unlock($fixture);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get($grant['url'])
            ->assertRedirectToRoute('users.confirm', $fixture['confirm']);
        $this->actingAs($fixture['admin']);
        $this->travel(6)->minutes();
        $this->get($grant['url'])->assertRedirectToRoute('users.confirm', $fixture['confirm']);
        $this->put($fixture['url'], $fixture['data'] + ['access_token' => $grant['token']])->assertRedirectToRoute('users.confirm', $fixture['confirm']);
    }

    public function test_non_admins_and_guests_cannot_open_or_submit_confirmation_prompts(): void
    {
        $this->get(route('users.confirm', ['action' => 'create']))->assertRedirectToRoute('login');
        $this->post(route('users.confirm.store', ['action' => 'create']), [])->assertRedirectToRoute('login');
        foreach (['health', 'emergency', 'finance', 'resident', 'pending'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get(route('users.confirm', ['action' => 'create']))->assertForbidden();
            $this->post(route('users.confirm.store', ['action' => 'create']), ['current_password' => self::ADMIN_PASSWORD])->assertForbidden();
        }
    }
}
