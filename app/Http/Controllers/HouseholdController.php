<?php

namespace App\Http\Controllers;

use App\ImportRecords;
use App\Models\Household;
use App\Models\Purok;
use App\Models\Resident;
use App\RegistryId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class HouseholdController extends Controller
{
    public function __construct(private readonly ImportRecords $imports) {}

    public function index(Request $request): View
    {
        $order = Household::registerOrder();
        $filters = $request->validate([
            'sort' => ['nullable', $order->rule()],
            'q' => ['nullable', 'string', 'max:100'],
            'purok_id' => ['bail', 'nullable', 'integer', 'min:1', 'exists:puroks,id'],
            'members' => ['nullable', 'string', Rule::in(['with', 'without'])],
            'review' => ['nullable', 'boolean'],
        ], [], ['purok_id' => 'purok']);
        $search = trim($filters['q'] ?? '');
        $purokId = $filters['purok_id'] ?? null;
        $memberFilter = $filters['members'] ?? '';
        $review = $request->boolean('review');
        $query = Household::query()->with(['purok:id,name', 'househead'])->withCount('residents')
            ->when($purokId, fn (Builder $query): Builder => $query->where('purok_id', $purokId))
            ->when($review, fn (Builder $query): Builder => $query->whereNull('household_no'))
            ->matching($search);

        if ($memberFilter === 'with') {
            $query->has('residents');
        } elseif ($memberFilter === 'without') {
            $query->doesntHave('residents');
        }

        return view('households.index', [
            'households' => $order->apply($query, $filters['sort'] ?? null)->paginate(10)->withQueryString(),
            'search' => $search, 'purokId' => $purokId, 'memberFilter' => $memberFilter,
            'review' => $review, 'filtered' => array_filter($filters) !== [], 'order' => $order, 'filters' => $filters,
            'puroks' => Purok::query()->orderBy('name')->get(['id', 'name']),
            'householdCount' => Household::count(), 'residentCount' => Resident::count(),
            'withoutResidentsCount' => Household::query()->doesntHave('residents')->count(),
            'reviewCount' => Household::query()->whereNull('household_no')->count(),
        ]);
    }

    public function show(Household $household): View
    {
        $today = now('Asia/Manila')->startOfDay();
        $adultBirthday = $today->copy()->subYearsNoOverflow(18)->toDateString();
        $seniorBirthday = $today->copy()->subYearsNoOverflow(60)->toDateString();
        $household->load(['purok:id,name', 'househead'])->loadCount([
            'residents',
            'residents as minors_count' => fn (Builder $query): Builder => $query->whereDate('birth_date', '>', $adultBirthday)->whereDate('birth_date', '<=', $today->toDateString()),
            'residents as seniors_count' => fn (Builder $query): Builder => $query->whereDate('birth_date', '<=', $seniorBirthday),
        ]);
        $residents = $household->residents()->orderBy('last_name')->orderBy('first_name')->orderBy('id')->paginate(10);

        $househeadOptions = auth()->user()->can('manage-households') && $household->residents_count > 1
            ? $household->residents()->orderBy('last_name')->orderBy('first_name')->orderBy('id')
                ->get(['id', 'first_name', 'middle_name', 'last_name', 'suffix'])
            : collect();

        return view('households.show', compact('household', 'residents', 'today', 'househeadOptions'));
    }

    public function create(Request $request): View
    {
        $selection = $request->validate(['purok_id' => ['bail', 'nullable', 'integer', 'min:1', 'exists:puroks,id']]);

        return view('households.create', [
            'household' => new Household(['purok_id' => $selection['purok_id'] ?? null]),
            'puroks' => Purok::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $household = $this->save($request, new Household);

        return redirect()->route('households.show', $household)->with('success', 'Household added successfully.');
    }

    public function updateHousehead(Request $request, Household $household): RedirectResponse
    {
        $data = $request->validate(['househead_id' => ['bail', 'required', 'integer', 'min:1']]);
        DB::transaction(function () use ($data, $household): void {
            $record = Household::query()->lockForUpdate()->findOrFail($household->id);
            $resident = $record->residents()->lockForUpdate()->find($data['househead_id']);
            if ($resident === null) {
                throw ValidationException::withMessages(['househead_id' => 'Choose a resident who belongs to this household.']);
            }

            if (! $resident->is_househead) {
                $record->househead()->update(['is_househead' => null]);
                $resident->is_househead = true;
                $resident->save();
            }
        }, 3);

        return redirect()->route('households.show', $household)->with('success', 'Househead updated.');
    }

    public function edit(Household $household): View
    {
        return view('households.edit', [
            'household' => $household,
            'puroks' => Purok::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Household $household): RedirectResponse
    {
        $saved = $this->save($request, $household);

        return redirect()->route('households.show', $saved)->with('success', 'Household updated successfully.');
    }

    private function save(Request $request, Household $household): Household
    {
        if (is_int($request->input('household_no'))) {
            $request->merge(['household_no' => (string) $request->input('household_no')]);
        }
        $data = $request->validate([
            'household_no' => Household::NUMBER_RULES,
            'purok_id' => ['bail', 'required', 'integer', 'min:1', 'exists:puroks,id'],
            'survey_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
        ], ['household_no.regex' => Household::INVALID_NUMBER], ['purok_id' => 'purok', 'household_no' => 'house number']);
        $data['household_no'] = RegistryId::household($data['household_no']);

        try {
            return DB::transaction(function () use ($data, $household): Household {
                if (! Purok::query()->lockForUpdate()->find($data['purok_id'])) {
                    throw ValidationException::withMessages(['purok_id' => 'The selected purok is no longer available.']);
                }
                $record = $household->exists ? Household::query()->lockForUpdate()->findOrFail($household->id) : new Household;
                if ($record->review_number !== $data['household_no'] && Household::query()->where('review_number', $data['household_no'])->exists()) {
                    throw ValidationException::withMessages(['household_no' => 'An older record may use this number. Review its survey details in the household register first.']);
                }
                $record->fill($data);
                $record->review_number = null;
                $record->save();
                $this->imports->syncSurveyNumber($record);

                return $record;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['household_no' => Household::DUPLICATE_NUMBER]);
        }
    }
}
