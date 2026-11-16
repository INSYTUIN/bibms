<?php

namespace App\Http\Controllers;

use App\Models\EmergencyIncident;
use App\UserNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PortalEmergencyController extends Controller
{
    public function index(Request $request): View
    {
        $incidents = EmergencyIncident::query()->where('reporter_user_id', $request->user()->id)->latest('id')->paginate(10);

        return view('portal.emergencies.index', compact('incidents'));
    }

    public function create(): View
    {
        return view('portal.emergencies.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(array_keys(EmergencyIncident::CATEGORY_LABELS))],
            'location' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'contact_phone' => ['required', 'string', 'max:30'],
        ]);
        $incident = DB::transaction(function () use ($request, $data): EmergencyIncident {
            $resident = $request->user()->resident;
            $incident = new EmergencyIncident($data);
            $incident->reporter_user_id = $request->user()->id;
            $incident->recorded_by = $request->user()->id;
            $incident->household_id = $resident->household_id;
            $incident->contact_name = mb_substr($resident->full_name, 0, 100);
            $incident->reported_at = now();
            $incident->priority = 'high';
            $incident->status = 'open';
            $incident->save();
            $incident->updates()->create([
                'event_type' => 'created', 'status' => 'open', 'user_id' => $request->user()->id,
                'resident_message' => 'Your emergency report has been received and is awaiting staff review.',
            ]);

            return $incident;
        });

        return redirect()->route('portal.emergencies.show', $incident)->with('success', 'Emergency report submitted. Track its status below.');
    }

    public function show(Request $request, string $incident, UserNotifications $notifications): View
    {
        $incident = EmergencyIncident::query()->where('reporter_user_id', $request->user()->id)->findOrFail($incident);
        $updates = $incident->updates()->select(['id', 'status', 'resident_message', 'created_at'])
            ->whereIn('event_type', ['created', 'response'])->latest('id')->paginate(10);

        $notifications->readReplies($request->user(), 'emergency_reply', $incident->id);

        return view('portal.emergencies.show', compact('incident', 'updates'));
    }
}
