<?php

namespace App\Http\Controllers;

use App\Messaging;
use App\Models\EmergencyIncident;
use App\Models\Household;
use App\Models\Purok;
use App\Models\User;
use App\OperationsStatistics;
use App\RecordDateRange;
use App\RecordOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EmergencyIncidentController extends Controller
{
    public function index(Request $request, OperationsStatistics $statistics): View
    {
        $order = new RecordOrder([
            'newest' => ['Most recently reported', ['reported_at' => 'desc', 'id' => 'desc']],
            'oldest' => ['Oldest reported first', ['reported_at' => 'asc', 'id' => 'asc']],
            'title' => ['Title A–Z', ['title' => 'asc', 'id' => 'asc']],
        ]);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'purok_id' => ['bail', 'nullable', 'integer', 'min:1', 'exists:puroks,id'],
            'status' => ['nullable', Rule::in(array_keys(EmergencyIncident::STATUS_LABELS))],
            'priority' => ['nullable', Rule::in(array_keys(EmergencyIncident::PRIORITY_LABELS))],
            'category' => ['nullable', Rule::in(array_keys(EmergencyIncident::CATEGORY_LABELS))],
            'sort' => ['nullable', $order->rule()],
            ...RecordDateRange::rules($request),
        ]);
        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? null;
        $priority = $filters['priority'] ?? null;
        $query = EmergencyIncident::query()->with('household');
        if ($status !== null) {
            $query->where('status', $status);
        }
        if ($priority !== null) {
            $query->where('priority', $priority);
        }
        if ($search !== '') {
            $query->where(function (Builder $query) use ($search): void {
                $query->whereLike('title', '%'.$search.'%')
                    ->orWhereLike('location', '%'.$search.'%')
                    ->orWhereLike('description', '%'.$search.'%')
                    ->orWhereHas('household', fn (Builder $household): Builder => $household->whereLike('household_no', '%'.$search.'%'));
                if (preg_match('/^EM-(\d+)$/i', $search, $matches)) {
                    $query->orWhereKey((int) $matches[1]);
                }
            });
        }
        if (isset($filters['purok_id'])) {
            $query->whereHas('household', fn (Builder $household): Builder => $household->where('purok_id', $filters['purok_id']));
        }
        if (isset($filters['category'])) {
            $query->where('category', $filters['category']);
        }
        RecordDateRange::apply($query, 'reported_at', $filters, utcTimestamp: true);
        ['purokCounts' => $purokCounts, 'categoryCounts' => $categoryCounts] = $statistics->emergencyBreakdown($query);
        $puroks = Purok::query()->pluck('name', 'id')->sort(SORT_NATURAL | SORT_FLAG_CASE);
        $incidents = $order->apply($query, $filters['sort'] ?? null)->paginate(10)->withQueryString();
        $statusCounts = $statistics->incidentStatusCounts();

        return view('emergency.index', compact('incidents', 'search', 'status', 'priority', 'statusCounts', 'purokCounts', 'categoryCounts', 'puroks', 'filters', 'order'));
    }

    public function create(): View
    {
        return view('emergency.create', [
            'incident' => new EmergencyIncident(['reported_at' => now()]),
            'households' => Household::query()->with('purok:id,name')->byHouseNumber()->get(['id', 'household_no', 'legacy_household_no', 'purok_id']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);
        $incident = DB::transaction(function () use ($request, $data): EmergencyIncident {
            $incident = new EmergencyIncident($data);
            $incident->recorded_by = $request->user()->id;
            $incident->save();
            $incident->updates()->create([
                'event_type' => 'created', 'status' => 'open',
                'previous_status' => null, 'user_id' => $request->user()->id,
            ]);

            return $incident;
        });

        return redirect()->route('emergency.show', $incident)->with('success', 'Incident recorded successfully.');
    }

    public function show(EmergencyIncident $incident, Messaging $messaging): View
    {
        $incident->load(['household.purok', 'recordedBy']);
        $updates = $incident->updates()->with('user')->latest('id')->paginate(10);
        $messageRecipient = User::query()->find($incident->reporter_user_id);
        $messageRecipient = $messageRecipient && $messaging->canContact(auth()->user(), $messageRecipient) ? $messageRecipient : null;

        return view('emergency.show', compact('incident', 'updates', 'messageRecipient'));
    }

    public function edit(EmergencyIncident $incident): View
    {
        return view('emergency.edit', [
            'incident' => $incident,
            'households' => Household::query()->with('purok:id,name')->byHouseNumber()->get(['id', 'household_no', 'legacy_household_no', 'purok_id']),
        ]);
    }

    public function update(Request $request, EmergencyIncident $incident): RedirectResponse
    {
        $data = $this->validatedData($request);
        DB::transaction(function () use ($request, $incident, $data): void {
            $record = EmergencyIncident::query()->lockForUpdate()->findOrFail($incident->id);
            $record->update($data);
            $record->updates()->create([
                'event_type' => 'details_updated', 'status' => $record->status,
                'previous_status' => $record->status, 'user_id' => $request->user()->id,
            ]);
        }, 3);

        return redirect()->route('emergency.show', $incident)->with('success', 'Incident details updated successfully.');
    }

    /** @return array<string, mixed> */
    private function validatedData(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(array_keys(EmergencyIncident::CATEGORY_LABELS))],
            'priority' => ['required', Rule::in(array_keys(EmergencyIncident::PRIORITY_LABELS))],
            'location' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'reported_at' => ['required', 'date_format:Y-m-d\\TH:i'],
            'household_id' => ['nullable', 'integer', 'exists:households,id'],
            'contact_name' => ['nullable', 'string', 'max:100'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
        ], [], ['household_id' => 'household', 'reported_at' => 'reported date and time']);

        $reportedAt = Carbon::createFromFormat('!Y-m-d\\TH:i', $data['reported_at'], 'Asia/Manila')->utc();
        if ($reportedAt->isFuture()) {
            throw ValidationException::withMessages(['reported_at' => 'The reported date and time cannot be in the future.']);
        }
        $data['reported_at'] = $reportedAt;

        return $data;
    }
}
