<?php

namespace App\Http\Controllers;

use App\Messaging;
use App\Models\HealthAppointment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class HealthAppointmentController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['status' => ['nullable', Rule::in(array_keys(HealthAppointment::STATUS_LABELS))]]);
        $status = $filters['status'] ?? null;
        $appointments = HealthAppointment::query()->with('resident')
            ->when($status, fn (Builder $query): Builder => $query->where('status', $status))
            ->orderByRaw("CASE WHEN status = 'requested' THEN 0 WHEN status = 'confirmed' THEN 1 ELSE 2 END")
            ->orderBy('preferred_date')->orderBy('id')->paginate(15)->withQueryString();

        return view('appointments.index', compact('appointments', 'status'));
    }

    public function show(HealthAppointment $appointment, Messaging $messaging): View
    {
        $appointment->load(['resident.household', 'user']);
        $updates = $appointment->updates()->latest('id')->paginate(10);
        $messageRecipient = $messaging->canContact(auth()->user(), $appointment->user) ? $appointment->user : null;

        return view('appointments.show', compact('appointment', 'updates', 'messageRecipient'));
    }

    public function update(Request $request, HealthAppointment $appointment): RedirectResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'status' => ['required', Rule::in(['confirmed', 'completed', 'declined', 'cancelled'])],
            'scheduled_at' => ['exclude_unless:status,confirmed', 'required', 'date_format:Y-m-d\TH:i'],
            'resident_message' => ['required', 'string', 'max:2000'],
        ]);
        $scheduledAt = isset($data['scheduled_at']) ? Carbon::createFromFormat('!Y-m-d\TH:i', $data['scheduled_at'], 'Asia/Manila')->utc() : null;
        if ($scheduledAt && $scheduledAt->lte(now())) {
            throw ValidationException::withMessages(['scheduled_at' => 'Choose a future appointment time in Manila.']);
        }
        DB::transaction(function () use ($request, $appointment, $data, $scheduledAt): void {
            $record = HealthAppointment::query()->lockForUpdate()->findOrFail($appointment->id);
            if ($record->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'This appointment changed. Refresh and review the latest details.']);
            }
            if (! in_array($data['status'], HealthAppointment::TRANSITIONS[$record->status], true)) {
                throw ValidationException::withMessages(['status' => 'This status change is not available for the current appointment.']);
            }
            if ($data['status'] === 'completed' && $record->scheduled_at?->isFuture()) {
                throw ValidationException::withMessages(['status' => 'An appointment cannot be completed before its scheduled time.']);
            }
            $record->status = $data['status'];
            if ($scheduledAt) {
                $record->scheduled_at = $scheduledAt;
            }
            $record->resident_message = $data['resident_message'];
            $record->version++;
            $record->save();
            $record->logUpdate($request->user());
        }, 3);

        return redirect()->route('appointments.show', $appointment)->with('success', 'Appointment updated. The resident can see your reply in the portal.');
    }
}
