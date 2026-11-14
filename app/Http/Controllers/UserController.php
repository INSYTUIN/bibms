<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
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

    public function create(): View
    {
        $user = new User;
        $user->role = 'pending';

        return view('users.create', compact('user'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);

        DB::transaction(function () use ($request, $data): void {
            $this->lockAdministrator($request);
            $user = new User(Arr::only($data, ['name', 'email', 'password']));
            $user->role = $data['role'];
            $user->save();
        }, 3);

        return redirect()->route('users.index')->with('success', 'Staff account created successfully.');
    }

    public function edit(User $user): View
    {
        abort_if($user->resident_id !== null || $user->accessRequest()->exists(), 404);

        return view('users.edit', compact('user'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_if($user->resident_id !== null || $user->accessRequest()->exists(), 404);
        $data = $this->validatedData($request, $user);

        DB::transaction(function () use ($request, $user, $data): void {
            $administrator = $this->lockAdministrator($request);
            $account = $administrator->is($user)
                ? $administrator
                : User::query()->lockForUpdate()->findOrFail($user->id);

            abort_if($account->resident_id !== null || $account->accessRequest()->exists(), 404);

            if ($administrator->is($account) && $data['role'] !== 'admin') {
                throw ValidationException::withMessages([
                    'role' => 'You cannot change your own administrator role.',
                ]);
            }

            $account->fill(Arr::only($data, ['name', 'email']));
            $account->role = $data['role'];
            if (! empty($data['password'])) {
                $account->password = $data['password'];
                $account->remember_token = Str::random(60);
            }
            $account->save();
        }, 3);

        return redirect()->route('users.index')->with('success', 'Staff account updated successfully.');
    }

    private function lockAdministrator(Request $request): User
    {
        $administrator = User::query()->lockForUpdate()->findOrFail($request->user()->id);
        abort_unless($administrator->role === 'admin', 403);

        return $administrator;
    }

    /** @return array<string, mixed> */
    private function validatedData(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'role' => ['required', Rule::in(array_keys(User::STAFF_ROLE_LABELS))],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
        ]);
    }
}
