<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Announcement;
use App\Models\BarangayProject;
use App\Models\EmergencyIncident;
use App\Models\HealthAppointment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PortalController extends Controller
{
    public function index(Request $request): View
    {
        $latestAnnouncements = Announcement::query()->visibleTo($request->user())->published()->with('images')->latest('published_at')->orderByDesc('id')->limit(3)->get();
        $upcomingActivities = Activity::upcoming()->withParticipation($request->user()->resident_id)
            ->orderBy('starts_at')->orderBy('id')->limit(5)->get();
        $alertCount = EmergencyIncident::query()->where('reporter_user_id', $request->user()->id)->whereIn('status', ['open', 'responding'])->count();
        $appointmentCount = HealthAppointment::query()->whereBelongsTo($request->user())->whereIn('status', ['requested', 'confirmed'])->count();
        $projects = BarangayProject::published()->withPublicBudget()->latest('published_at')->orderByDesc('id')
            ->paginate(12, pageName: 'projects_page')->fragment('barangay-projects');

        return view('portal.index', compact('latestAnnouncements', 'upcomingActivities', 'alertCount', 'appointmentCount', 'projects'));
    }

    public function edit(): View
    {
        return view('portal.account');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ]);
        $account = DB::transaction(function () use ($request, $data): User {
            $account = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($account->can('access-portal'), 403);
            if (! Hash::check($data['current_password'], $account->password)) {
                throw ValidationException::withMessages(['current_password' => 'Your current password is incorrect.']);
            }
            $account->password = $data['password'];
            $account->remember_token = Str::random(60);
            $account->save();

            return $account;
        });
        Auth::setUser($account);
        $request->session()->regenerate();

        return redirect()->route('portal.account')->with('success', 'Password updated.');
    }
}
