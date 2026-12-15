<?php

namespace App\Http\Controllers;

use App\Models\Resident;
use App\Models\User;
use App\RegistrationQrCode;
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
    private const LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '::1', '[::1]'];

    public function edit(Request $request, Resident $resident): View
    {
        $account = $resident->account()->first();
        $registrationId = null;
        $registrationQr = null;
        $registrationUsesLoopback = false;
        $issued = $request->session()->get('issued_registration');

        if ($account === null && ($issued['resident_id'] ?? null) === $resident->id
            && $resident->acceptsPortalRegistration(hash('sha256', $issued['id']))) {
            $registrationId = $issued['id'];
            $registrationUrl = route('resident-register');
            $origin = config('app.portal_registration_origin');
            if (filled($origin) && in_array($request->getHost(), self::LOOPBACK_HOSTS, true)) {
                $registrationUrl = rtrim($origin, '/').route('resident-register', absolute: false);
            }

            $registrationUsesLoopback = in_array(parse_url($registrationUrl, PHP_URL_HOST), self::LOOPBACK_HOSTS, true);
            $registrationQr = RegistrationQrCode::image($registrationUrl.'#register='.$registrationId);
        }

        return view('resident-access.account', compact('resident', 'account', 'registrationId', 'registrationQr', 'registrationUsesLoopback'));
    }

    public function issueRegistrationId(Request $request, Resident $resident): RedirectResponse
    {
        $registrationId = DB::transaction(function () use ($request, $resident): string {
            $this->lockAdministrator($request);
            $record = Resident::query()->lockForUpdate()->findOrFail($resident->id);
            if ($record->account()->exists()) {
                throw ValidationException::withMessages(['registration_id' => 'This resident already has an account. Manage that login from this page.']);
            }

            $id = $record->reference.'-'.strtoupper(bin2hex(random_bytes(12)));
            $record->portal_registration_hash = hash('sha256', $id);
            $record->portal_registration_expires_at = now()->addDays(30);
            $record->save();

            return $id;
        }, 3);

        return redirect()->route('residents.account.edit', $resident)->with('issued_registration', [
            'resident_id' => $resident->id,
            'id' => $registrationId,
        ]);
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
            $record->clearPortalRegistration();
            $record->save();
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
