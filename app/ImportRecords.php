<?php

namespace App;

use App\Models\Budget;
use App\Models\DataImportItem;
use App\Models\EmergencyIncident;
use App\Models\FinanceTransaction;
use App\Models\HealthRecord;
use App\Models\Household;
use App\Models\Purok;
use App\Models\Resident;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class ImportRecords
{
    public const TYPES = [
        'households' => ['label' => 'Households', 'gate' => 'manage-households', 'route' => 'households.index', 'columns' => ['household_no', 'purok', 'survey_date']],
        'residents' => ['label' => 'Residents', 'gate' => 'manage-residents', 'route' => 'residents.index', 'columns' => ['household_no', 'first_name', 'middle_name', 'last_name', 'suffix', 'birth_date', 'sex', 'civil_status', 'contact_phone']],
        'emergency' => ['label' => 'Emergency incidents', 'gate' => 'access-emergency', 'route' => 'emergency.index', 'columns' => ['title', 'category', 'priority', 'location', 'description', 'reported_at', 'household_no', 'contact_name', 'contact_phone']],
        'health' => ['label' => 'Health visits', 'gate' => 'access-health', 'route' => 'health.index', 'columns' => ['resident_id', 'service_type', 'visited_on', 'provider_name', 'visit_notes', 'follow_up_on']],
        'budgets' => ['label' => 'Budget allocations', 'gate' => 'access-finance', 'route' => 'finance.budgets.index', 'columns' => ['name', 'fiscal_year', 'allocated_amount', 'notes']],
        'finance' => ['label' => 'Finance ledger', 'gate' => 'access-finance', 'route' => 'finance.transactions.index', 'columns' => ['type', 'transaction_date', 'amount', 'budget_name', 'description', 'party_name', 'reference_no', 'notes']],
    ];

    public function fingerprint(string $type, array $data): string
    {
        ksort($data);

        return hash_hmac('sha256', $type.'|'.json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), config('app.key'));
    }

    /** @return array{rows: list<array{line: int, data: array, fingerprint: string}>, errors: list<array{line: int, message: string}>} */
    public function validate(string $type, array $rows, bool $confirming = false): array
    {
        $valid = [];
        $errors = [];
        $seen = [];
        $reserved = [];
        foreach ($rows as $row) {
            $data = $row['values'];
            $validator = Validator::make($data, $this->rules($type), ['household_no.regex' => Household::INVALID_NUMBER]);
            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $message) {
                    $errors[] = ['line' => $row['line'], 'message' => $message];
                }

                continue;
            }
            $data = $validator->validated();
            try {
                $data = $this->normalize($type, $data);
                if ($confirming && ($row['parent_id'] ?? null) !== $this->parentId($type, $data)) {
                    throw new InvalidArgumentException('The linked record changed after preview. Check the register and upload the file again.');
                }
            } catch (InvalidArgumentException $exception) {
                $errors[] = ['line' => $row['line'], 'message' => $exception->getMessage()];

                continue;
            }
            $fingerprint = $this->rowFingerprint($type, $data);
            if (isset($seen[$fingerprint]) || DataImportItem::query()->where('type', $type)->where('fingerprint', $fingerprint)->exists() || $this->alreadyExists($type, $data)) {
                $errors[] = ['line' => $row['line'], 'message' => 'This row duplicates an existing record or another row in the file. Existing records are never overwritten.'];

                continue;
            }
            $seen[$fingerprint] = true;
            if ($type === 'finance' && $data['type'] === 'expense') {
                $budget = Budget::query()->find($data['budget_id']);
                if ($budget === null) {
                    $errors[] = ['line' => $row['line'], 'message' => 'The selected budget no longer exists.'];

                    continue;
                }
                $reserved[$budget->id] = ($reserved[$budget->id] ?? 0) + $data['amount_cents'];
                $available = $budget->allocated_cents - (int) $budget->transactions()->postedExpenses()->sum('amount_cents');
                if ($reserved[$budget->id] > $available) {
                    $errors[] = ['line' => $row['line'], 'message' => 'The file expenses exceed the remaining allocation of '.Money::format($available).' for '.$budget->name.'.'];

                    continue;
                }
            }
            $valid[] = ['line' => $row['line'], 'data' => $data, 'fingerprint' => $fingerprint];
        }

        return ['rows' => $valid, 'errors' => $errors];
    }

    public function parentId(string $type, array $data): ?int
    {
        return match ($type) {
            'households' => $data['purok_id'],
            'residents', 'emergency' => $data['household_id'],
            'health' => $data['resident_id'],
            default => null,
        };
    }

    public function lockReferences(string $type, array $rows): void
    {
        if ($type === 'finance') {
            $expenses = array_filter($rows, fn (array $row): bool => ($row['values']['type'] ?? '') === 'expense');
            if ($expenses !== []) {
                Budget::query()->where(function (Builder $query) use ($expenses): void {
                    foreach ($expenses as $row) {
                        $query->orWhere(function (Builder $budget) use ($row): void {
                            $budget->where('name', $row['values']['budget_name'] ?? '')
                                ->where('fiscal_year', (int) substr($row['values']['transaction_date'] ?? '', 0, 4));
                        });
                    }
                })->orderBy('id')->lockForUpdate()->get();
            }
        }
        $parent = match ($type) {
            'households' => Purok::class,
            'residents', 'emergency' => Household::class,
            'health' => Resident::class,
            default => null,
        };
        if ($parent !== null) {
            $parent::query()->whereKey(array_filter(array_column($rows, 'parent_id')))->orderBy('id')->lockForUpdate()->get(['id']);
        }
    }

    public function create(string $type, array $data, User $actor): int
    {
        if ($type === 'households') {
            return Household::create($data)->id;
        }
        if ($type === 'residents') {
            return Resident::create($data)->id;
        }
        if ($type === 'emergency') {
            $record = new EmergencyIncident($data);
            $record->recorded_by = $actor->id;
            $record->save();
            $record->updates()->create(['event_type' => 'created', 'status' => 'open', 'user_id' => $actor->id]);

            return $record->id;
        }
        if ($type === 'health') {
            $record = new HealthRecord($data);
            $record->recorded_by = $actor->id;
            $record->updated_by = $actor->id;
            $record->follow_up_status = ! empty($data['follow_up_on']) ? 'pending' : 'none';
            $record->save();
            $record->logUpdate($actor, 'created');

            return $record->id;
        }
        if ($type === 'budgets') {
            $record = new Budget(Arr::except($data, ['allocated_cents']));
            $record->allocated_cents = $data['allocated_cents'];
            $record->recorded_by = $actor->id;
            $record->updated_by = $actor->id;
            $record->save();
            $record->logChange($actor, 'budget_created');

            return $record->id;
        }
        $record = new FinanceTransaction(Arr::except($data, ['amount_cents', 'budget_id']));
        $record->entry_token = (string) Str::uuid();
        $record->budget_id = $data['budget_id'];
        $record->amount_cents = $data['amount_cents'];
        $record->recorded_by = $actor->id;
        $record->save();
        $record->logChange($actor, 'transaction_posted');

        return $record->id;
    }

    private function normalize(string $type, array $data): array
    {
        if ($type === 'households') {
            $purokId = RegistryId::parse($data['purok'], 'PRK');
            $purok = $purokId !== null ? Purok::query()->find($purokId)
                : Purok::query()->where('name_key', mb_strtolower(RegistryId::purokName($data['purok'])))->first();
            if (! $purok) {
                throw new InvalidArgumentException('Unknown purok. Register it first, then use its exact name or ID.');
            }
            $data['purok_id'] = $purok->id;
            unset($data['purok']);
            $data['household_no'] = RegistryId::household($data['household_no']);
            if (Household::query()->where('review_number', $data['household_no'])->exists()) {
                throw new InvalidArgumentException('An older household may use this survey number. Resolve it in the register first.');
            }
        }
        if (in_array($type, ['residents', 'emergency'], true)) {
            $data['household_id'] = null;
            if ($data['household_no'] !== null) {
                $number = RegistryId::household($data['household_no']);
                $data['household_id'] = $number === null ? null : Household::query()->where('household_no', $number)->value('id');
                if (! $data['household_id']) {
                    throw new InvalidArgumentException('The household number does not exist. Confirm the survey number in the household register first.');
                }
            }
            unset($data['household_no']);
        }
        if ($type === 'emergency') {
            $reportedAt = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['reported_at'], 'Asia/Manila')->utc();
            if ($reportedAt->isFuture() || $reportedAt->year < 1900) {
                throw new InvalidArgumentException('Reported date/time must be between 1900 and now, using Manila time.');
            }
            $data['reported_at'] = $reportedAt->format('Y-m-d H:i:s');
        }
        if ($type === 'health') {
            $residentId = RegistryId::parse((string) $data['resident_id'], 'RES')
                ?? filter_var($data['resident_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (! $residentId || ! Resident::query()->whereKey($residentId)->exists()) {
                throw new InvalidArgumentException('Use an existing resident ID from the resident register.');
            }
            $data['resident_id'] = $residentId;
        }
        if ($type === 'budgets') {
            $data['fiscal_year'] = (int) $data['fiscal_year'];
            $data['allocated_cents'] = Money::parse($data['allocated_amount']);
            unset($data['allocated_amount']);
        }
        if ($type === 'finance') {
            $data['amount_cents'] = Money::parse($data['amount']);
            $data['budget_id'] = null;
            if ($data['type'] === 'income' && ! empty($data['budget_name'])) {
                throw new InvalidArgumentException('Collections must have a blank budget_name.');
            }
            if ($data['type'] === 'expense') {
                $budget = Budget::query()->where('name', $data['budget_name'])->where('fiscal_year', (int) substr($data['transaction_date'], 0, 4))->first();
                if ($budget === null) {
                    throw new InvalidArgumentException('The expense budget does not exist for the transaction year. Import budgets first.');
                }
                $data['budget_id'] = $budget->id;
            }
            unset($data['amount'], $data['budget_name']);
        }

        return $data;
    }

    private function rowFingerprint(string $type, array $data): string
    {
        $identity = Arr::only($data, $this->identityColumns($type));

        return $this->fingerprint($type, array_map(fn (mixed $value): mixed => is_string($value) ? mb_strtolower($value) : $value, $identity));
    }

    public function syncSurveyNumber(Household $household): void
    {
        if ($household->wasChanged('household_no')) {
            DataImportItem::query()->where('type', 'households')->where('record_id', $household->id)
                ->update(['fingerprint' => $this->rowFingerprint('households', ['household_no' => $household->household_no])]);
        }
    }

    private function alreadyExists(string $type, array $data): bool
    {
        if ($type === 'residents') {
            return Resident::query()->where('household_id', $data['household_id'])->matchingPerson(new Resident($data))->exists();
        }

        $query = match ($type) {
            'households' => Household::query(),
            'emergency' => EmergencyIncident::query(),
            'health' => HealthRecord::query(),
            'budgets' => Budget::withTrashed(),
            'finance' => FinanceTransaction::query(),
        };
        foreach ($this->identityColumns($type) as $column) {
            if (in_array($column, ['birth_date', 'visited_on', 'follow_up_on', 'transaction_date'], true) && $data[$column] !== null) {
                $query->whereDate($column, $data[$column]);
            } else {
                $query->where($column, $data[$column]);
            }
        }

        return $query->exists();
    }

    private function identityColumns(string $type): array
    {
        return match ($type) {
            'households' => ['household_no'],
            'residents' => ['household_id', 'first_name', 'middle_name', 'last_name', 'suffix', 'birth_date'],
            'emergency' => ['title', 'category', 'location', 'reported_at', 'description'],
            'health' => ['resident_id', 'service_type', 'visited_on', 'provider_name', 'follow_up_on'],
            'budgets' => ['name', 'fiscal_year'],
            'finance' => ['type', 'transaction_date', 'amount_cents', 'budget_id', 'description', 'party_name', 'reference_no'],
        };
    }

    private function rules(string $type): array
    {
        $today = now('Asia/Manila')->toDateString();
        $date = ['date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:'.$today];

        return match ($type) {
            'households' => [
                'household_no' => Household::NUMBER_RULES, 'purok' => ['required', 'string', 'max:100'],
                'survey_date' => ['required', ...$date],
            ],
            'residents' => [
                'household_no' => Household::NUMBER_RULES, 'first_name' => ['required', 'string', 'max:100'],
                'middle_name' => ['nullable', 'string', 'max:100'], 'last_name' => ['required', 'string', 'max:100'],
                'suffix' => ['nullable', 'string', 'max:20'], 'birth_date' => ['nullable', ...$date],
                'sex' => ['nullable', Rule::in(Resident::SEX_OPTIONS)], 'civil_status' => ['nullable', Rule::in(Resident::CIVIL_STATUS_OPTIONS)],
                'contact_phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?(?=.*[0-9])[0-9 ()-]+$/D'],
            ],
            'emergency' => [
                'title' => ['required', 'string', 'max:150'], 'category' => ['required', Rule::in(array_keys(EmergencyIncident::CATEGORY_LABELS))],
                'priority' => ['required', Rule::in(array_keys(EmergencyIncident::PRIORITY_LABELS))], 'location' => ['required', 'string', 'max:255'],
                'description' => ['required', 'string', 'max:5000'], 'reported_at' => ['required', 'date_format:Y-m-d\TH:i'],
                'household_no' => ['nullable', 'string', 'max:30'], 'contact_name' => ['nullable', 'string', 'max:100'], 'contact_phone' => ['nullable', 'string', 'max:30'],
            ],
            'health' => [
                'resident_id' => ['required', 'regex:/^(?:RES-)?[0-9]{1,19}$/iD'], 'service_type' => ['required', Rule::in(array_keys(HealthRecord::SERVICE_LABELS))],
                'visited_on' => ['required', ...$date], 'provider_name' => ['nullable', 'string', 'max:150'],
                'visit_notes' => ['required', 'string', 'max:5000'],
                'follow_up_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:visited_on', 'before_or_equal:9999-12-31'],
            ],
            'budgets' => [
                'name' => ['required', 'string', 'max:150'], 'fiscal_year' => ['required', 'integer', 'between:1900,9999'],
                'allocated_amount' => ['required', 'string', 'max:20'], 'notes' => ['nullable', 'string', 'max:3000'],
            ],
            'finance' => [
                'type' => ['required', Rule::in(['income', 'expense'])], 'transaction_date' => ['required', ...$date],
                'amount' => ['required', 'string', 'max:20'], 'budget_name' => ['required_if:type,expense', 'nullable', 'string', 'max:150'],
                'description' => ['required', 'string', 'max:255'], 'party_name' => ['nullable', 'string', 'max:150'],
                'reference_no' => ['nullable', 'string', 'max:100'], 'notes' => ['nullable', 'string', 'max:2000'],
            ],
        };
    }
}
