<?php

namespace App\Http\Controllers;

use App\Messaging;
use App\Models\HealthAppointment;
use App\Models\HealthRecord;
use App\RecordDateRange;
use App\RecordOrder;
use App\RegistryId;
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
        $order = new RecordOrder([
            'queue' => ['Pending requests first', ['preferred_date' => 'asc', 'id' => 'asc']],
            'earliest' => ['Earliest preferred date', ['preferred_date' => 'asc', 'id' => 'asc']],
            'latest' => ['Latest preferred date', ['preferred_date' => 'desc', 'id' => 'desc']],
            'newest' => ['Newest submitted requests', ['created_at' => 'desc', 'id' => 'desc']],
        ]);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(HealthAppointment::STATUS_LABELS))],
            'service_type' => ['nullable', Rule::in(array_keys(HealthRecord::SERVICE_LABELS))],
            'sort' => ['nullable', $order->rule()],
            ...RecordDateRange::rules($request),
        ]);
        $search = trim($filters['q'] ?? '');
        $query = HealthAppointment::query()->with('resident');
        foreach (['status', 'service_type'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        foreach (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $query->where(function (Builder $appointments) use ($term): void {
                $appointments->whereHas('resident', fn (Builder $resident) => $resident->matchingNameOrId($term));
                if ($id = RegistryId::parse($term, 'AP')) {
                    $appointments->orWhereKey($id);
                }
            });
        }
        RecordDateRange::apply($query, 'preferred_date', $filters);
        if (($filters['sort'] ?? 'queue') === 'queue') {
            $query->orderByRaw("CASE WHEN status = 'requested' THEN 0 WHEN status = 'confirmed' THEN 1 ELSE 2 END");
        }
        $appointments = $order->apply($query, $filters['sort'] ?? null)->paginate(15)->withQueryString();

        return view('appointments.index', compact('appointments', 'filters', 'search', 'order'));
    }

    public function show(HealthAppointment $appointment, Messaging $messaging): View
    {
        $appointment->load(['resident.household.purok', 'user']);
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
