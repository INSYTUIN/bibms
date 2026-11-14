<?php

namespace App;

use App\Models\EmergencyIncident;
use App\Models\FinanceTransaction;
use App\Models\HealthRecord;
use App\Models\Household;
use App\Models\Resident;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Report
{
    public const TYPES = [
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

    public function query(): Builder
    {
        $query = match ($this->type) {
            'households' => Household::query()->withCount('residents'),
            'residents' => Resident::query()->with('household:id,household_no,purok'),
            'emergency' => EmergencyIncident::query(),
            'health' => HealthRecord::query()
                ->select(['id', 'resident_id', 'service_type', 'visited_on', 'follow_up_on', 'follow_up_status'])
                ->with(['resident:id,household_id,first_name,middle_name,last_name,suffix', 'resident.household:id,household_no']),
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
            $query->where($column, '>=', $this->from->startOfDay()->utc())
                ->where($column, '<', $this->to->addDay()->startOfDay()->utc());
        } else {
            $query->whereBetween($column, [$this->from->toDateString(), $this->to->format('Y-m-d').' 23:59:59']);
        }

        return $query->orderBy($column)->orderBy('id');
    }

    /** @return array<string, string> */
    public function summary(): array
    {
        return match ($this->type) {
            'households' => [
                'Registered households' => number_format($this->query()->count()),
                'Puroks represented' => number_format($this->query()->distinct()->count('purok')),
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
            'households' => ['Household no.', 'Purok', 'Address', 'Current residents', 'Registered (Manila)'],
            'residents' => ['Resident name', 'Household no.', 'Purok', 'Sex', 'Registered (Manila)'],
            'emergency' => ['Reference', 'Title', 'Category', 'Priority', 'Current status', 'Location', 'Reported (Manila)', 'Resolved (Manila)'],
            'health' => ['Reference', 'Resident name', 'Household no.', 'Visit date', 'Service', 'Follow-up date', 'Current follow-up status'],
            'finance' => ['Reference', 'Transaction date', 'Type', 'Description', 'Payer / payee', 'Receipt / voucher', 'Budget', 'Amount (PHP)', 'Current status'],
        };
    }

    /** @return list<string> */
    public function row(Model $record): array
    {
        $values = match ($this->type) {
            'households' => [
                $record->household_no, $record->purok, $record->address, $record->residents_count,
                $record->created_at->timezone('Asia/Manila')->format('Y-m-d H:i'),
            ],
            'residents' => [
                $record->full_name, $record->household?->household_no, $record->household?->purok, $record->sex,
                $record->created_at->timezone('Asia/Manila')->format('Y-m-d H:i'),
            ],
            'emergency' => [
                $record->reference, $record->title, EmergencyIncident::CATEGORY_LABELS[$record->category],
                EmergencyIncident::PRIORITY_LABELS[$record->priority], EmergencyIncident::STATUS_LABELS[$record->status],
                $record->location, $record->reported_at->timezone('Asia/Manila')->format('Y-m-d H:i'),
                $record->resolved_at?->timezone('Asia/Manila')->format('Y-m-d H:i'),
            ],
            'health' => [
                $record->reference, $record->resident?->full_name, $record->resident?->household?->household_no,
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
