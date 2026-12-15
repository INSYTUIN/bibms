<?php

namespace App;

use App\Models\EmergencyIncident;
use App\Models\EvacuationCenter;
use App\Models\EvacuationStay;
use App\Models\FinanceTransaction;
use App\Models\HealthRecord;
use App\Models\Household;
use App\Models\Purok;
use App\Models\Resident;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Report
{
    public const TYPES = [
        'puroks' => [
            'title' => 'Purok population and households', 'gate' => 'view-households', 'icon' => 'pin',
            'description' => 'Compare current household and resident counts and registrations by purok.',
            'date_label' => 'registration date',
            'note' => 'Current totals use the register at the time of reporting. Registrations in the selected period are attributed to their current purok.',
        ],
        'households' => [
            'title' => 'Household registrations', 'gate' => 'view-households', 'icon' => 'household',
            'description' => 'Registered households, their puroks, and current resident counts.',
            'date_label' => 'registration date',
            'note' => 'Resident counts reflect current household membership.',
        ],
        'residents' => [
            'title' => 'Resident registrations', 'gate' => 'view-residents', 'icon' => 'people',
            'description' => 'Registered residents and their linked households.',
            'date_label' => 'registration date',
            'note' => 'Household links reflect the current resident register.',
        ],
        'emergency' => [
            'title' => 'Emergency incidents', 'gate' => 'access-emergency', 'icon' => 'shield',
            'description' => 'Reported incidents, priorities, and response statuses.',
            'date_label' => 'reported date',
            'note' => 'Statuses reflect the current incident records, including later resolutions.',
        ],
        'evacuations' => [
            'title' => 'Evacuation centers and attendance', 'gate' => 'access-emergency', 'icon' => 'household',
            'description' => 'Review arrivals, departures, capacity, and current occupancy by center.',
            'date_label' => 'arrival and departure dates',
            'note' => 'Arrivals and departures count attendance events in the selected period. Occupancy and center status are current.',
        ],
        'health' => [
            'title' => 'Health visits', 'gate' => 'access-health', 'icon' => 'heart',
            'description' => 'Visits, service types, and follow-up schedules.',
            'date_label' => 'visit date',
            'note' => 'Follow-up statuses are current. Private visit and follow-up notes are excluded.',
        ],
        'finance' => [
            'title' => 'Finance ledger', 'gate' => 'access-finance', 'icon' => 'wallet',
            'description' => 'Collections and expenses with exact peso totals and ledger references.',
            'date_label' => 'transaction date',
            'note' => 'Totals include posted entries only. Voided entries remain listed. Budget allocations are available in Finance & budget.',
        ],
    ];

    public function __construct(
        public readonly string $type,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    /** @return array{title: string, gate: string, icon: string, description: string, date_label: string, note: string} */
    public function definition(): array
    {
        return self::TYPES[$this->type];
    }

    public function includesAllGroups(): bool
    {
        return in_array($this->type, ['puroks', 'evacuations'], true);
    }

    public function query(): Builder
    {
        if ($this->type === 'puroks') {
            return Purok::query()->withCount([
                'households', 'residents',
                'households as new_households_count' => fn (Builder $query): Builder => $this->during($query, 'households.created_at'),
                'residents as new_residents_count' => fn (Builder $query): Builder => $this->during($query, 'residents.created_at'),
            ])->orderByDesc('residents_count')->orderByDesc('households_count')->orderBy('name')->orderBy('id');
        }

        if ($this->type === 'evacuations') {
            return EvacuationCenter::query()->withCount([
                'occupants',
                'stays as arrivals_count' => fn (Builder $query): Builder => $this->during($query, 'checked_in_at'),
                'stays as departures_count' => fn (Builder $query): Builder => $this->during($query, 'checked_out_at'),
            ])->orderBy('name')->orderBy('id');
        }

        $query = match ($this->type) {
            'households' => Household::query()->with(['purok:id,name', 'househead'])->withCount('residents'),
            'residents' => Resident::query()->with(['household:id,household_no,legacy_household_no,purok_id', 'household.purok:id,name']),
            'emergency' => EmergencyIncident::query(),
            'health' => HealthRecord::query()
                ->select(['id', 'resident_id', 'service_type', 'visited_on', 'follow_up_on', 'follow_up_status'])
                ->with(['resident:id,household_id,first_name,middle_name,last_name,suffix', 'resident.household:id,household_no,legacy_household_no']),
            'finance' => FinanceTransaction::query()
                ->select(['id', 'budget_id', 'type', 'transaction_date', 'amount_cents', 'description', 'party_name', 'reference_no', 'status'])
                ->with('budget:id,name'),
        };
        $column = match ($this->type) {
            'households', 'residents' => 'created_at',
            'emergency' => 'reported_at',
            'health' => 'visited_on',
            'finance' => 'transaction_date',
        };

        if (in_array($this->type, ['households', 'residents', 'emergency'], true)) {
            $this->during($query, $column);
        } else {
            $query->whereBetween($column, [$this->from->toDateString(), $this->to->format('Y-m-d').' 23:59:59']);
        }

        return $query->orderBy($column)->orderBy('id');
    }

    private function during(Builder $query, string $column): Builder
    {
        return $query->where($column, '>=', $this->from->startOfDay()->utc())
            ->where($column, '<', $this->to->addDay()->startOfDay()->utc());
    }

    /** @return array<string, string> */
    public function summary(): array
    {
        return match ($this->type) {
            'puroks' => [
                'Registered puroks' => number_format(Purok::count()),
                'Current households' => number_format(Household::count()),
                'Current residents' => number_format(Resident::count()),
                'Households registered in period' => number_format($this->during(Household::query(), 'created_at')->count()),
                'Residents registered in period' => number_format($this->during(Resident::query(), 'created_at')->count()),
            ],
            'evacuations' => [
                'Registered centers' => number_format(EvacuationCenter::count()),
                'Arrivals in period' => number_format($this->during(EvacuationStay::query(), 'checked_in_at')->count()),
                'Departures in period' => number_format($this->during(EvacuationStay::query(), 'checked_out_at')->count()),
                'Currently inside' => number_format(EvacuationStay::query()->whereNull('checked_out_at')->count()),
            ],
            'households' => [
                'Registered households' => number_format($this->query()->count()),
                'Puroks represented' => number_format($this->query()->distinct()->count('purok_id')),
            ],
            'residents' => [
                'Registered residents' => number_format($this->query()->count()),
                'Households represented' => number_format($this->query()->distinct()->count('household_id')),
            ],
            'emergency' => [
                'Reported incidents' => number_format($this->query()->count()),
                'Currently active' => number_format($this->query()->whereIn('status', ['open', 'responding'])->count()),
                'Currently resolved' => number_format($this->query()->where('status', 'resolved')->count()),
            ],
            'health' => [
                'Visits recorded' => number_format($this->query()->count()),
                'Residents served' => number_format($this->query()->distinct()->count('resident_id')),
                'Pending follow-ups' => number_format($this->query()->pendingFollowUps()->count()),
            ],
            'finance' => [
                'Posted collections' => Money::format((int) $this->query()->posted()->where('type', 'income')->sum('amount_cents')),
                'Posted expenses' => Money::format((int) $this->query()->postedExpenses()->sum('amount_cents')),
                'Voided entries' => number_format($this->query()->where('status', 'voided')->count()),
            ],
        };
    }

    /** @return list<string> */
    public function headings(): array
    {
        return match ($this->type) {
            'puroks' => ['Purok ID', 'Purok', 'Current households', 'Current residents', 'Household registrations in period', 'Resident registrations in period'],
            'evacuations' => ['Center ID', 'Center', 'Location', 'Current status', 'Capacity', 'Arrivals in period', 'Departures in period', 'Currently inside'],
            'households' => ['Household no.', 'Purok', 'Date of survey', 'Current residents', 'Registered (Manila)', 'Purok ID', 'Househead'],
            'residents' => ['Resident name', 'Household no.', 'Purok', 'Sex', 'Registered (Manila)', 'Resident ID', 'Purok ID'],
            'emergency' => ['Reference', 'Title', 'Category', 'Priority', 'Current status', 'Location', 'Reported (Manila)', 'Resolved (Manila)'],
            'health' => ['Reference', 'Resident name', 'Household no.', 'Visit date', 'Service', 'Follow-up date', 'Current follow-up status'],
            'finance' => ['Reference', 'Transaction date', 'Type', 'Description', 'Payer / payee', 'Receipt / voucher', 'Budget', 'Amount (PHP)', 'Current status'],
        };
    }

    /** @return list<string> */
    public function row(Model $record): array
    {
        $values = match ($this->type) {
            'puroks' => [
                $record->reference, $record->name, $record->households_count, $record->residents_count,
                $record->new_households_count, $record->new_residents_count,
            ],
            'evacuations' => [
                $record->reference, $record->name, $record->address, $record->is_open ? 'Open for check-in' : 'Closed to arrivals',
                $record->capacity, $record->arrivals_count, $record->departures_count, $record->occupants_count,
            ],
            'households' => [
                $record->number_label, $record->purok->name, $record->survey_date?->format('Y-m-d'), $record->residents_count,
                $record->created_at?->timezone('Asia/Manila')->format('Y-m-d H:i'), $record->purok->reference, $record->househead?->full_name,
            ],
            'residents' => [
                $record->full_name, $record->household->number_label, $record->household->purok->name, $record->sex,
                $record->created_at?->timezone('Asia/Manila')->format('Y-m-d H:i'), $record->reference, $record->household->purok->reference,
            ],
            'emergency' => [
                $record->reference, $record->title, EmergencyIncident::CATEGORY_LABELS[$record->category],
                EmergencyIncident::PRIORITY_LABELS[$record->priority], EmergencyIncident::STATUS_LABELS[$record->status],
                $record->location, $record->reported_at->timezone('Asia/Manila')->format('Y-m-d H:i'),
                $record->resolved_at?->timezone('Asia/Manila')->format('Y-m-d H:i'),
            ],
            'health' => [
                $record->reference, $record->resident?->full_name, $record->resident?->household?->number_label,
                $record->visited_on->toDateString(), HealthRecord::SERVICE_LABELS[$record->service_type],
                $record->follow_up_on?->toDateString(), HealthRecord::FOLLOW_UP_LABELS[$record->follow_up_status],
            ],
            'finance' => [
                $record->reference, $record->transaction_date->toDateString(), FinanceTransaction::TYPE_LABELS[$record->type],
                $record->description, $record->party_name, $record->reference_no, $record->budget?->name,
                Money::decimal($record->amount_cents), FinanceTransaction::STATUS_LABELS[$record->status],
            ],
        };

        return array_map(fn (mixed $value): string => (string) $value, $values);
    }
}
