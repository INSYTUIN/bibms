<?php

namespace App\Http\Controllers;

use App\Messaging;
use App\Models\HealthRecord;
use App\Models\Purok;
use App\Models\Resident;
use App\OperationsStatistics;
use App\RecordDateRange;
use App\RecordOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class HealthRecordController extends Controller
{
    public function index(Request $request, OperationsStatistics $statistics): View
    {
        $order = new RecordOrder([
            'newest' => ['Most recent visit', ['visited_on' => 'desc', 'id' => 'desc']],
            'oldest' => ['Oldest visit first', ['visited_on' => 'asc', 'id' => 'asc']],
        ]);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'resident_id' => ['nullable', 'integer', 'exists:residents,id'],
            'purok_id' => ['bail', 'nullable', 'integer', 'min:1', 'exists:puroks,id'],
            'service_type' => ['nullable', Rule::in(array_keys(HealthRecord::SERVICE_LABELS))],
            'follow_up' => ['nullable', Rule::in(array_keys(HealthRecord::FILTER_LABELS))],
            'sort' => ['nullable', $order->rule()],
            ...RecordDateRange::rules($request),
        ]);
        $search = trim($filters['q'] ?? '');
        $serviceType = $filters['service_type'] ?? null;
        $followUp = $filters['follow_up'] ?? null;
        $selectedResident = isset($filters['resident_id']) ? Resident::findOrFail($filters['resident_id']) : null;
        $query = HealthRecord::query()->with('resident.household');
        if ($selectedResident) {
            $query->whereBelongsTo($selectedResident);
        }
        if (isset($filters['purok_id'])) {
            $query->whereHas('resident.household', fn (Builder $household): Builder => $household->where('purok_id', $filters['purok_id']));
        }
        if ($serviceType !== null) {
            $query->where('service_type', $serviceType);
        }
        if (in_array($followUp, ['overdue', 'due_today'], true)) {
            $query->pendingFollowUps();
            $today = now('Asia/Manila')->startOfDay();
            if ($followUp === 'overdue') {
                $query->where('follow_up_on', '<', $today->toDateString());
            } else {
                $query->where('follow_up_on', '>=', $today->toDateString())
                    ->where('follow_up_on', '<', $today->copy()->addDay()->toDateString());
            }
        } elseif ($followUp !== null) {
            $query->where('follow_up_status', $followUp);
        }
        foreach (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $query->where(function (Builder $query) use ($term): void {
                $query->whereHas('resident', function (Builder $resident) use ($term): void {
                    $resident->matchingNameOrId($term);
                });
                if (preg_match('/^HR-(\d+)$/i', $term, $matches)) {
                    $query->orWhereKey((int) $matches[1]);
                }
            });
        }
        RecordDateRange::apply($query, 'visited_on', $filters);
        ['purokCounts' => $purokCounts, 'serviceCounts' => $serviceCounts] = $statistics->healthBreakdown($query);
        $puroks = Purok::query()->pluck('name', 'id')->sort(SORT_NATURAL | SORT_FLAG_CASE);
        $records = $order->apply($query, $filters['sort'] ?? null)->paginate(10)->withQueryString();
        ['recordCount' => $recordCount, 'pendingCount' => $pendingCount, 'overdueCount' => $overdueCount] = $statistics->healthTotals();

        return view('health.index', compact('records', 'search', 'serviceType', 'followUp', 'selectedResident', 'recordCount', 'pendingCount', 'overdueCount', 'purokCounts', 'serviceCounts', 'puroks', 'filters', 'order'));
    }

    public function create(Request $request): View
    {
        $selection = $request->validate(['resident_id' => ['nullable', 'integer', 'exists:residents,id']]);

        return view('health.create', [
            'record' => new HealthRecord(['resident_id' => $selection['resident_id'] ?? null, 'visited_on' => now('Asia/Manila')->toDateString()]),
            'residents' => Resident::query()->with('household')->orderBy('last_name')->orderBy('first_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);
        $record = DB::transaction(function () use ($request, $data): HealthRecord {
            $record = new HealthRecord($data);
            $record->recorded_by = $request->user()->id;
            $record->updated_by = $request->user()->id;
            $record->follow_up_status = $record->follow_up_on ? 'pending' : 'none';
            $record->save();
            $record->logUpdate($request->user(), 'created');

            return $record;
        });

        return redirect()->route('health.show', $record)->with('success', 'Health visit recorded successfully.');
    }

    public function show(HealthRecord $record, Messaging $messaging): View
    {
        $record->load(['resident.household', 'resident.account', 'recordedBy', 'updatedBy']);
        $updates = $record->updates()->with('user')->latest('id')->paginate(10);
        $messageRecipient = $record->resident->account;
        $messageRecipient = $messageRecipient && $messaging->canContact(auth()->user(), $messageRecipient) ? $messageRecipient : null;

        return view('health.show', compact('record', 'updates', 'messageRecipient'));
    }

    public function edit(HealthRecord $record): View
    {
        return view('health.edit', [
            'record' => $record,
            'residents' => Resident::query()->with('household')->orderBy('last_name')->orderBy('first_name')->get(),
        ]);
    }

    public function update(Request $request, HealthRecord $record): RedirectResponse
    {
        $data = $this->validatedData($request, true);
        DB::transaction(function () use ($request, $record, $data): void {
            $entry = HealthRecord::query()->lockForUpdate()->findOrFail($record->id);
            if ($entry->version !== (int) $data['expected_version']) {
                throw ValidationException::withMessages(['expected_version' => 'This health record changed. Review the latest version before saving.']);
            }
            $previousFollowUp = $entry->follow_up_on?->toDateString();
            $entry->fill(Arr::except($data, ['expected_version']));
            if ($entry->follow_up_on?->toDateString() !== $previousFollowUp) {
                $entry->follow_up_status = $entry->follow_up_on ? 'pending' : 'none';
                $entry->follow_up_completed_at = null;
            }
            $entry->updated_by = $request->user()->id;
            $entry->version++;
            $entry->save();
            $entry->logUpdate($request->user(), 'details_updated');
        }, 3);

        return redirect()->route('health.show', $record)->with('success', 'Health visit updated successfully.');
    }

    /** @return array<string, mixed> */
    private function validatedData(Request $request, bool $editing = false): array
    {
        $rules = [
            'resident_id' => ['required', 'integer', 'exists:residents,id'],
            'service_type' => ['required', Rule::in(array_keys(HealthRecord::SERVICE_LABELS))],
            'visited_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'provider_name' => ['nullable', 'string', 'max:150'],
            'visit_notes' => ['required', 'string', 'max:5000'],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:visited_on'],
        ];
        if ($editing) {
            $rules['expected_version'] = ['required', 'integer', 'min:1'];
        }

        return $request->validate($rules, [], ['resident_id' => 'resident', 'visited_on' => 'visit date', 'follow_up_on' => 'follow-up date']);
    }
}
