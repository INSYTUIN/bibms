<?php

namespace App\Http\Controllers;

use App\Models\Resident;
use App\Models\User;
use App\RegistryId;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ResidentRegistrationController extends Controller
{
    private const PREVIEW = 'resident_registration_preview';

    private const INVALID_ID = 'This registration ID is unavailable. Check the full ID, sign in if you already have an account, or ask the barangay for a new ID.';

    public function create(Request $request): View
    {
        $request->session()->forget(self::PREVIEW);

        return view('portal.register');
    }

    public function preview(Request $request): RedirectResponse
    {
        $request->session()->forget(self::PREVIEW);
        $data = $request->validate([
            'registration_id' => ['bail', 'required', 'string', 'max:50', 'regex:/^RES-[0-9]{6,19}-[0-9a-f]{24}$/iD'],
        ], ['registration_id.regex' => 'Enter the full registration ID issued by the barangay, including the characters after your resident number.']);

        $registrationId = strtoupper($data['registration_id']);
        [$prefix, $number] = explode('-', $registrationId, 3);
        $id = RegistryId::parse($prefix.'-'.$number, 'RES');
        $hash = hash('sha256', $registrationId);
        $resident = $id === null ? null : Resident::find($id);
        if (! $resident?->acceptsPortalRegistration($hash)) {
            throw ValidationException::withMessages(['registration_id' => self::INVALID_ID]);
        }

        $request->session()->put(self::PREVIEW, [
            'resident_id' => $resident->id,
            'name' => $resident->full_name,
            'registration_hash' => $hash,
            'confirmation' => Str::random(40),
            'scanned' => $request->routeIs('resident-register.scan'),
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        return redirect()->route('resident-register.confirm');
    }

    public function confirm(Request $request): View|RedirectResponse
    {
        $preview = $this->activePreview($request);
        $resident = $preview === null ? null : Resident::find($preview['resident_id']);
        if ($preview === null || ! $this->matchesPreview($resident, $preview)) {
            return $this->restart($request);
        }

        return view('portal.register', [
            'resident' => $resident,
            'confirmation' => $preview['confirmation'],
            'scanned' => $preview['scanned'] ?? false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $preview = $this->activePreview($request);
        if ($preview === null) {
            return $this->restart($request);
        }

        $confirmation = $request->input('registration_confirmation');
        if (! is_string($confirmation) || ! hash_equals($preview['confirmation'], $confirmation)) {
            return redirect()->route('resident-register.confirm')
                ->withErrors(['registration_confirmation' => 'Review the resident shown here before creating the account.']);
        }

        $passwordRules = ['bail', 'required', 'string', 'min:8', 'max:72', 'not_regex:/\x00/'];
        if (! ($preview['scanned'] ?? false)) {
            $passwordRules[] = 'confirmed';
        }
        $data = $request->validate([
            'email' => ['bail', 'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => $passwordRules,
        ]);
        if (strlen($data['password']) > 72) {
            throw ValidationException::withMessages(['password' => 'Use a shorter password if it contains special characters.']);
        }

        try {
            $user = DB::transaction(function () use ($data, $preview): ?User {
                $resident = Resident::query()->lockForUpdate()->find($preview['resident_id']);
                if (! $this->matchesPreview($resident, $preview)) {
                    return null;
                }

                $account = new User(['name' => Str::limit($resident->full_name, 255, ''), 'email' => $data['email'], 'password' => Hash::make($data['password'])]);
                $account->role = 'resident';
                $account->resident()->associate($resident);
                $account->save();
                $resident->clearPortalRegistration();
                $resident->save();

                return $account;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            if (User::query()->where('resident_id', $preview['resident_id'])->exists()) {
                return $this->restart($request);
            }
            throw ValidationException::withMessages(['email' => 'This email address already has an account. Please sign in.']);
        }

        if ($user === null) {
            return $this->restart($request);
        }

        $request->session()->forget(self::PREVIEW);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('portal.index')->with('success', 'Your account is ready.');
    }

    /** @return array{resident_id: int, name: string, registration_hash: string, confirmation: string, scanned?: bool, expires_at: int}|null */
    private function activePreview(Request $request): ?array
    {
        $preview = $request->session()->get(self::PREVIEW);

        return $preview && $preview['expires_at'] > now()->timestamp ? $preview : null;
    }

    /** @param array{name: string, registration_hash: string} $preview */
    private function matchesPreview(?Resident $resident, array $preview): bool
    {
        return $resident !== null
            && $resident->full_name === $preview['name']
            && $resident->acceptsPortalRegistration($preview['registration_hash']);
    }

    private function restart(Request $request): RedirectResponse
    {
        $request->session()->forget(self::PREVIEW);

        return redirect()->route('resident-register')
            ->withErrors(['registration_id' => 'This confirmation has expired or the record changed. Check your registration ID again.']);
    }

    public function show(Request $request): View
    {
        $accessRequest = $request->user()->accessRequest()->firstOrFail();

        return view('portal.access-status', compact('accessRequest'));
    }
}
