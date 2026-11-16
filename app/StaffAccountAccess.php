<?php

namespace App;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StaffAccountAccess
{
    public function prompt(string $action, ?User $user = null): RedirectResponse
    {
        return redirect()->route('users.confirm', ['action' => $action, 'user' => $user?->id]);
    }

    public function token(Request $request): ?string
    {
        $token = $request->isMethod('GET') ? $request->query('access') : $request->input('access_token');

        return is_string($token) && Str::isUuid($token) ? $token : null;
    }

    public function issue(Request $request, string $action, ?User $user, string $password): string
    {
        $administrator = User::query()->findOrFail($request->user()->id);
        abort_unless($administrator->role === 'admin', 403);
        if (! Hash::check($password, $administrator->password)) {
            throw ValidationException::withMessages(['current_password' => 'Your current admin password is incorrect. The account form has not been opened.']);
        }
        $nonce = $request->session()->get('staff_account_session');
        if (! is_string($nonce)) {
            $nonce = Str::random(64);
            $request->session()->put('staff_account_session', $nonce);
        }
        $token = (string) Str::uuid();
        Cache::put('staff-account-access:'.$token, [
            'actor_id' => $administrator->id, 'action' => $action, 'target_id' => $user?->id,
            'session_stamp' => $this->stamp($nonce), 'password_stamp' => $this->stamp($administrator->password),
            'expires_at' => now()->addMinutes(5)->timestamp,
        ], now()->addMinutes(5));

        return $token;
    }

    public function allowed(Request $request, string $action, ?User $user = null, ?User $administrator = null): bool
    {
        $token = $this->token($request);
        $nonce = $request->session()->get('staff_account_session');
        if ($token === null || ! is_string($nonce)) {
            return false;
        }
        $grant = Cache::get('staff-account-access:'.$token);
        if (! is_array($grant)) {
            return false;
        }
        $administrator ??= User::query()->find($request->user()->id);

        return $administrator !== null && $administrator->role === 'admin'
            && ($grant['actor_id'] ?? null) === $administrator->id
            && ($grant['action'] ?? null) === $action && ($grant['target_id'] ?? null) === $user?->id
            && ($grant['expires_at'] ?? 0) > now()->timestamp
            && hash_equals($grant['session_stamp'], $this->stamp($nonce))
            && hash_equals($grant['password_stamp'], $this->stamp($administrator->password));
    }

    /** @param Closure(User): void $operation */
    public function execute(Request $request, string $action, ?User $user, Closure $operation): bool
    {
        $token = $this->token($request);
        if ($token === null) {
            return false;
        }
        try {
            return Cache::lock('staff-account-access-lock:'.$token, 30)->block(3, function () use ($request, $action, $user, $operation, $token): bool {
                return DB::transaction(function () use ($request, $action, $user, $operation, $token): bool {
                    $administrator = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                    abort_unless($administrator->role === 'admin', 403);
                    if (! $this->allowed($request, $action, $user, $administrator)) {
                        return false;
                    }
                    $operation($administrator);
                    Cache::forget('staff-account-access:'.$token);

                    return true;
                }, 3);
            });
        } catch (LockTimeoutException) {
            return false;
        }
    }

    private function stamp(string $value): string
    {
        return hash_hmac('sha256', $value, config('app.key'));
    }
}
