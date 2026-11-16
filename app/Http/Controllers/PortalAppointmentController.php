<?php

namespace App\Http\Controllers;

use App\Models\HealthAppointment;
use App\Models\HealthRecord;
use App\Models\User;
use App\UserNotifications;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PortalAppointmentController extends Controller
{
    public function index(Request $request): View
    {
        $appointments = HealthAppointment::query()->whereBelongsTo($request->user())->latest('id')->paginate(10);

        return view('portal.appointments.index', compact('appointments'));
    }

    public function create(): View
    {
        return view('portal.appointments.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $today = now('Asia/Manila');
        $data = $request->validate([
            'service_type' => ['required', Rule::in(array_keys(HealthRecord::SERVICE_LABELS))],
            'preferred_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->copy()->addDays(180)->toDateString()],
            'preferred_period' => ['required', Rule::in(array_keys(HealthAppointment::PERIOD_LABELS))],
            'appointment_reason' => ['nullable', 'string', 'max:2000'],
            'contact_phone' => ['required', 'string', 'max:30'],
        ]);
        $appointment = DB::transaction(function () use ($request, $data): HealthAppointment {
            $account = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($account->can('access-portal'), 403);
            $duplicate = HealthAppointment::query()->whereBelongsTo($account)
                ->where('preferred_date', '>=', $data['preferred_date'])
                ->where('preferred_date', '<', CarbonImmutable::parse($data['preferred_date'])->addDay()->toDateString())
                ->where('preferred_period', $data['preferred_period'])->where('service_type', $data['service_type'])
                ->whereIn('status', ['requested', 'confirmed'])->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['preferred_date' => 'You already have an active request for this service and period.']);
            }
            $appointment = new HealthAppointment($data);
            $appointment->user_id = $account->id;
            $appointment->resident_id = $account->resident_id;
            $appointment->save();
            $appointment->logUpdate($account);

            return $appointment;
        }, 3);

        return redirect()->route('portal.appointments.show', $appointment)->with('success', 'Appointment requested. Wait for the health center to confirm your schedule.');
    }

    public function show(Request $request, string $appointment, UserNotifications $notifications): View
    {
        $appointment = HealthAppointment::query()->whereBelongsTo($request->user())->findOrFail($appointment);
        $updates = $appointment->updates()->latest('id')->paginate(10);

        $notifications->readReplies($request->user(), 'health_reply', $appointment->id);

        return view('portal.appointments.show', compact('appointment', 'updates'));
    }

    public function update(Request $request, string $appointment): RedirectResponse
    {
        $appointment = HealthAppointment::query()->whereBelongsTo($request->user())->findOrFail($appointment);
        $data = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        DB::transaction(function () use ($request, $appointment, $data): void {
            $record = HealthAppointment::query()->whereBelongsTo($request->user())->lockForUpdate()->findOrFail($appointment->id);
            if ($record->version !== (int) $data['version'] || ! in_array($record->status, ['requested', 'confirmed'], true)) {
                throw ValidationException::withMessages(['version' => 'This appointment changed or can no longer be cancelled. Refresh and try again.']);
            }
            $record->status = 'cancelled';
            $record->resident_message = 'Cancelled by the resident.';
            $record->version++;
            $record->save();
            $record->logUpdate($request->user());
        }, 3);

        return redirect()->route('portal.appointments.show', $appointment)->with('success', 'Appointment cancelled.');
    }
}
