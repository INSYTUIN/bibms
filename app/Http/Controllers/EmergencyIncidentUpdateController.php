<?php

namespace App\Http\Controllers;

use App\Models\EmergencyIncident;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmergencyIncidentUpdateController extends Controller
{
    public function store(Request $request, EmergencyIncident $incident): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(EmergencyIncident::STATUS_LABELS))],
            'notes' => ['required', 'string', 'max:5000'],
            'resident_message' => ['nullable', 'string', 'max:2000'],
            'expected_status' => ['required', Rule::in(array_keys(EmergencyIncident::STATUS_LABELS))],
        ]);

        DB::transaction(function () use ($request, $incident, $data): void {
            $record = EmergencyIncident::query()->lockForUpdate()->findOrFail($incident->id);
            if ($record->status !== $data['expected_status']) {
                throw ValidationException::withMessages([
                    'status' => 'The incident status changed. Review the latest status and submit again.',
                ]);
            }
            $previousStatus = $record->status;
            if ($data['status'] === 'resolved' && $previousStatus !== 'resolved') {
                $record->resolved_at = now();
            } elseif ($data['status'] !== 'resolved') {
                $record->resolved_at = null;
            }
            $record->status = $data['status'];
            $record->save();
            $record->updates()->create([
                'event_type' => 'response', 'previous_status' => $previousStatus, 'status' => $record->status,
                'notes' => $data['notes'], 'resident_message' => $data['resident_message'] ?? null, 'user_id' => $request->user()->id,
            ]);
        }, 3);

        return redirect()->route('emergency.show', $incident)->with('success', 'Response update added successfully.');
    }
}
