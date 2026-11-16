<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\StaffAccountAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(array_keys(User::STAFF_ROLE_LABELS))],
        ]);
        $search = trim($filters['q'] ?? '');
        $role = $filters['role'] ?? null;
        $users = User::query()->whereNull('resident_id')->whereDoesntHave('accessRequest')
            ->when($search !== '', fn (Builder $query): Builder => $query->where(
                fn (Builder $names): Builder => $names->whereLike('name', '%'.$search.'%')->orWhereLike('email', '%'.$search.'%')
            ))
            ->when($role !== null, fn (Builder $query): Builder => $query->where('role', $role))
            ->orderBy('name')->orderBy('id')->paginate(10)->withQueryString();

        return view('users.index', compact('users', 'search', 'role'));
    }

    public function create(Request $request, StaffAccountAccess $access): View|RedirectResponse
    {
        if (! $access->allowed($request, 'create')) {
            return $access->prompt('create');
        }
        $user = new User;
        $user->role = 'pending';
        $accessToken = $access->token($request);

        return view('users.create', compact('user', 'accessToken'));
    }

    public function store(Request $request, StaffAccountAccess $access): RedirectResponse
    {
        $saved = $access->execute($request, 'create', null, function (User $administrator) use ($request): void {
            $data = $this->validatedData($request);
            $user = new User(Arr::only($data, ['name', 'email', 'password']));
            $user->role = $data['role'];
            $user->save();
        });
        if (! $saved) {
            return $access->prompt('create');
        }

        return redirect()->route('users.index')->with('success', 'Staff account created successfully.');
    }

    public function edit(Request $request, User $user, StaffAccountAccess $access): View|RedirectResponse
    {
        abort_if($user->resident_id !== null || $user->accessRequest()->exists(), 404);
        if (! $access->allowed($request, 'edit', $user)) {
            return $access->prompt('edit', $user);
        }
        $accessToken = $access->token($request);

        return view('users.edit', compact('user', 'accessToken'));
    }

    public function update(Request $request, User $user, StaffAccountAccess $access): RedirectResponse
    {
        abort_if($user->resident_id !== null || $user->accessRequest()->exists(), 404);
        $saved = $access->execute($request, 'edit', $user, function (User $administrator) use ($request, $user): void {
            $account = $administrator->is($user)
                ? $administrator
                : User::query()->lockForUpdate()->findOrFail($user->id);
            abort_if($account->resident_id !== null || $account->accessRequest()->exists(), 404);
            $data = $this->validatedData($request, $account);
            if ($administrator->is($account) && $data['role'] !== 'admin') {
                throw ValidationException::withMessages(['role' => 'You cannot change your own administrator role.']);
            }
            $account->fill(Arr::only($data, ['name', 'email']));
            $account->role = $data['role'];
            if (! empty($data['password'])) {
                $account->password = $data['password'];
                $account->remember_token = Str::random(60);
            }
            $account->save();
        });
        if (! $saved) {
            return $access->prompt('edit', $user);
        }

        return redirect()->route('users.index')->with('success', 'Staff account updated successfully.');
    }

    /** @return array<string, mixed> */
    private function validatedData(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'access_token' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'role' => ['required', Rule::in(array_keys(User::STAFF_ROLE_LABELS))],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
        ]);
    }
}
