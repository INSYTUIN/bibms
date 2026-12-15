<?php

namespace App\Http\Controllers;

use App\DeleteRecords;
use App\Models\Activity;
use App\Models\User;
use App\UserNotifications;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ActivityController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['period' => ['nullable', Rule::in(['upcoming', 'past'])]]);
        $period = $filters['period'] ?? 'upcoming';
        $user = $request->user();
        $query = Activity::withParticipation($user->can('access-portal') ? $user->resident_id : null);
        if ($period === 'past') {
            $query->where('starts_at', '<', now('UTC')->startOfMinute())->orderByDesc('starts_at')->orderByDesc('id');
        } else {
            $query->upcoming()->orderBy('starts_at')->orderBy('id');
        }
        $activities = $query->paginate(15)->withQueryString();

        return view('activities.index', compact('activities', 'period'));
    }

    public function create(): View
    {
        return view('activities.create');
    }

    public function show(Request $request, Activity $activity, UserNotifications $notifications): View
    {
        $notifications->readSource($request->user(), 'activity', (string) $activity->id);

        $activity->loadCount('participants');
        if ($request->user()->can('access-portal')) {
            $activity->has_joined = $activity->participants()->whereKey($request->user()->resident_id)->exists();
        }

        return view('activities.show', compact('activity'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(array_keys(Activity::CATEGORIES))],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'location' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:3000'],
            'ideal_headcount' => Activity::HEADCOUNT_RULES,
        ]);
        $startsAt = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['starts_at'], 'Asia/Manila')->utc();
        if ($startsAt->lt(now('UTC')->startOfMinute())) {
            throw ValidationException::withMessages(['starts_at' => 'Choose a current or future date and time in Manila.']);
        }
        $data['starts_at'] = $startsAt;
        DB::transaction(function () use ($request, $data): void {
            $admin = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($admin->role === 'admin', 403);
            $activity = new Activity($data);
            $activity->created_by = $admin->id;
            $activity->save();
        }, 3);

        return redirect()->route('activities.index')->with('success', 'Activity added to the community schedule.');
    }

    public function updateHeadcount(Request $request, Activity $activity): RedirectResponse
    {
        $data = $request->validate(['ideal_headcount' => ['present', ...Activity::HEADCOUNT_RULES]]);
        DB::transaction(function () use ($request, $activity, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('manage-activities');
            Activity::query()->lockForUpdate()->findOrFail($activity->id)->update($data);
        }, 3);

        return redirect()->route('activities.show', $activity)->with('success', 'Ideal headcount updated.');
    }

    public function destroy(Request $request, Activity $activity, DeleteRecords $deletion): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:255'], 'confirm_delete' => ['accepted']]);
        $deletion->delete('activities', [$activity->id], $request->user(), $data['password'], [$activity->id => $deletion->fingerprint($activity)]);

        return redirect()->route('activities.index')->with('success', 'Activity removed from the community schedule.');
    }
}
