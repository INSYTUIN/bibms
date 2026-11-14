<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ResidentRegistrationController extends Controller
{
    public function create(): View
    {
        return view('portal.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'address' => ['required', 'string', 'max:255'],
            'contact_phone' => ['required', 'string', 'max:30'],
        ]);
        try {
            $user = DB::transaction(function () use ($data): User {
                $user = new User(Arr::only($data, ['name', 'email', 'password']));
                $user->role = 'pending';
                $user->save();
                $user->accessRequest()->create(Arr::only($data, ['birth_date', 'address', 'contact_phone']));

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'This email address already has an account. Please sign in.']);
        }
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('resident-access.status')->with('success', 'Registration received. Barangay staff will verify your resident account.');
    }

    public function show(Request $request): View
    {
        $accessRequest = $request->user()->accessRequest()->firstOrFail();

        return view('portal.access-status', compact('accessRequest'));
    }
}
