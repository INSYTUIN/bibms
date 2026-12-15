<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ActivityParticipationController extends Controller
{
    public function store(Request $request, Activity $activity): RedirectResponse
    {
        $data = $request->validate([
            'return_to' => ['nullable', Rule::in(['overview', 'schedule', 'details'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $joined = DB::transaction(function () use ($request, $activity): bool {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($user)->authorize('access-portal');
            $record = Activity::query()->lockForUpdate()->findOrFail($activity->id);
            if ($record->participants()->whereKey($user->resident_id)->exists()) {
                return false;
            }
            if (! $record->acceptsSignups()) {
                throw ValidationException::withMessages(['activity' => 'This activity has already started.']);
            }

            $record->participants()->attach($user->resident_id);

            return true;
        }, 3);

        $destination = match ($data['return_to'] ?? 'schedule') {
            'overview' => route('portal.index'),
            'details' => route('activities.show', $activity),
            'schedule' => route('activities.index', array_intersect_key($data, ['page' => true])),
        };
        $response = redirect($destination.'#activity-'.$activity->id);

        return $joined ? $response->with('joined_activity', $activity->title) : $response;
    }
}
