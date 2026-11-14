<?php

namespace App\Http\Controllers;

use App\Models\Resident;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ResidentAccountController extends Controller
{
    public function edit(Resident $resident): View
    {
        $account = $resident->account()->first();

        return view('resident-access.account', compact('resident', 'account'));
    }

    public function store(Request $request, Resident $resident): RedirectResponse
    {
        $data = $this->validatedData($request);
        $this->saveAccount(function () use ($request, $resident, $data): void {
            $this->lockAdministrator($request);
            $record = Resident::query()->lockForUpdate()->findOrFail($resident->id);
            if ($record->account()->exists()) {
                throw ValidationException::withMessages(['email' => 'This resident already has an account.']);
            }
            $account = new User(['name' => $record->full_name, 'email' => $data['email'], 'password' => $data['password']]);
            $account->resident_id = $record->id;
            $account->role = 'resident';
            $account->save();
        });

        return redirect()->route('residents.account.edit', $resident)->with('success', 'Resident login created. Give the sign-in details directly to the verified resident.');
    }

    public function update(Request $request, Resident $resident): RedirectResponse
    {
        $account = $resident->account()->firstOrFail();
        $data = $this->validatedData($request, $account);
        $this->saveAccount(function () use ($request, $resident, $data): void {
            $this->lockAdministrator($request);
            $record = Resident::query()->lockForUpdate()->findOrFail($resident->id);
            $account = $record->account()->lockForUpdate()->firstOrFail();
            $account->email = $data['email'];
            $account->role = $data['access'] === 'active' ? 'resident' : 'pending';
            $account->remember_token = Str::random(60);
            if (! empty($data['password'])) {
                $account->password = $data['password'];
            }
            $account->save();
        });

        return redirect()->route('residents.account.edit', $resident)->with('success', 'Resident account updated.');
    }

    private function saveAccount(Closure $operation): void
    {
        try {
            DB::transaction($operation, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'This email address already has an account.']);
        }
    }

    private function lockAdministrator(Request $request): void
    {
        $admin = User::query()->lockForUpdate()->findOrFail($request->user()->id);
        abort_unless($admin->role === 'admin', 403);
    }

    private function validatedData(Request $request, ?User $account = null): array
    {
        return $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($account?->id)],
            'password' => [$account ? 'nullable' : 'required', 'string', 'min:8', 'max:255', 'confirmed'],
            'access' => [$account ? 'required' : 'nullable', Rule::in(['active', 'suspended'])],
        ]);
    }
}
