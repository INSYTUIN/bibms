<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\Purok;
use App\Models\Resident;
use App\Models\ResidentAccessRequest;
use App\RecordOrder;
use App\RegistryId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ResidentController extends Controller
{
    public function index(Request $request): View
    {
        $order = new RecordOrder([
            'name' => ['Last name A–Z', ['last_name' => 'asc', 'first_name' => 'asc', 'id' => 'asc']],
            'name_desc' => ['Last name Z–A', ['last_name' => 'desc', 'first_name' => 'desc', 'id' => 'asc']],
            'newest' => ['Newest registered', ['created_at' => 'desc', 'id' => 'desc']],
            'oldest' => ['Earliest registered', ['created_at' => 'asc', 'id' => 'asc']],
        ]);
        $filters = $request->validate([
            'sort' => ['nullable', $order->rule()],
            'q' => ['nullable', 'string', 'max:100'],
            'purok_id' => ['bail', 'nullable', 'integer', 'min:1', 'exists:puroks,id'],
            'household_id' => ['bail', 'nullable', 'integer', 'min:1', 'exists:households,id'],
        ]);
        $search = trim($filters['q'] ?? '');
        $householdId = $filters['household_id'] ?? null;
        $purokId = $filters['purok_id'] ?? null;
        $query = Resident::query()->with('household.purok:id,name');
        if ($purokId) {
            $query->whereHas('household', fn (Builder $household): Builder => $household->where('purok_id', $purokId));
        }

        if ($householdId !== null) {
            $query->where('household_id', $householdId);
        }

        foreach (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $query->where(function (Builder $query) use ($term): void {
                $query->matchingNameOrId($term)
                    ->orWhereHas('household', function (Builder $household) use ($term): void {
                        $household->whereLike('household_no', '%'.$term.'%')
                            ->orWhereHas('purok', fn (Builder $purok): Builder => $purok->whereLike('name', '%'.$term.'%'));
                        if ($id = RegistryId::parse($term, 'PRK')) {
                            $household->orWhere('purok_id', $id);
                        }
                    });
            });
        }

        $residents = $order->apply($query, $filters['sort'] ?? null)->paginate(10)->withQueryString();
        $puroks = Purok::query()->get(['id', 'name'])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
        $households = Household::query()->byHouseNumber()
            ->get(['id', 'household_no', 'legacy_household_no', 'purok_id']);
        $householdsByPurok = $households->groupBy('purok_id');
        $selectedHousehold = $households->find($householdId);

        $requests = $request->user()->can('manage-users')
            ? ResidentAccessRequest::query()->with('user')
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->latest('id')->paginate(15, ['*'], 'requests_page')->withQueryString()->fragment('legacy-resident-requests')
            : null;

        return view('residents.index', compact('residents', 'householdsByPurok', 'selectedHousehold', 'search', 'householdId', 'puroks', 'purokId', 'requests', 'order', 'filters'));
    }

    public function create(Request $request): View
    {
        $selection = $request->validate(['household_id' => ['bail', 'nullable', 'integer', 'min:1', Rule::exists('households', 'id')->whereNotNull('household_no')]]);
        $households = $this->householdOptions($request, $selection['household_id'] ?? null);

        return view('residents.create', [
            'resident' => new Resident(['household_id' => $selection['household_id'] ?? null]),
            'households' => $households,
            'needsReview' => $households->isEmpty() && Household::query()->exists(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $resident = $this->save($request, new Resident);

        return redirect()->route('residents.show', $resident)->with('success', 'Resident registered successfully.');
    }

    public function show(Resident $resident): View
    {
        $resident->load(['household.purok', 'household.househead', 'account']);

        return view('residents.show', compact('resident'));
    }

    public function edit(Request $request, Resident $resident): View
    {
        return view('residents.edit', [
            'resident' => $resident,
            'households' => $this->householdOptions($request, $resident->household_id, editing: true),
        ]);
    }

    public function update(Request $request, Resident $resident): RedirectResponse
    {
        $resident = $this->save($request, $resident);

        return redirect()->route('residents.show', $resident)->with('success', 'Resident updated successfully.');
    }

    /** @return Collection<int, Household> */
    private function householdOptions(Request $request, ?int $selectedId, bool $editing = false): Collection
    {
        $currentId = $editing ? $selectedId : null;
        $columns = ['id', 'household_no', 'legacy_household_no', 'purok_id'];
        $households = Household::query()->whereNotNull('household_no')->with('purok:id,name')
            ->byHouseNumber()->limit(20)->get($columns);
        $selectedId = filter_var($request->old('household_id', $selectedId), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($selectedId !== false && ! $households->contains('id', $selectedId)) {
            $selected = Household::query()->with('purok:id,name')->find($selectedId, $columns);
            if ($selected !== null && ($selected->household_no !== null || $selected->id === $currentId)) {
                $households->prepend($selected);
            }
        }

        return $households->sortBy('household_no', SORT_NATURAL);
    }

    private function save(Request $request, Resident $resident): Resident
    {
        $data = $request->validate([
            'household_id' => ['bail', 'required', 'integer', 'min:1', 'exists:households,id'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:20'],
            'birth_date' => ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'sex' => ['nullable', 'string', Rule::in(Resident::SEX_OPTIONS)],
            'civil_status' => ['nullable', 'string', Rule::in(Resident::CIVIL_STATUS_OPTIONS)],
            'contact_phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?(?=.*[0-9])[0-9 ()-]+$/D'],
        ], [], ['household_id' => 'household', 'birth_date' => 'date of birth']);

        return DB::transaction(function () use ($data, $resident): Resident {
            $householdIds = array_filter([$resident->household_id, $data['household_id']]);
            $households = Household::query()->whereKey($householdIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $household = $households->get($data['household_id']);
            $record = $resident->exists ? Resident::query()->lockForUpdate()->findOrFail($resident->id) : new Resident;
            if ($record->exists && ! $households->has($record->household_id)) {
                throw ValidationException::withMessages(['household_id' => 'This resident’s household changed while you were editing. Check their current profile and try again.']);
            }
            if (! $household || ($household->household_no === null && $record->household_id !== $household->id)) {
                throw ValidationException::withMessages(['household_id' => 'Choose a household with a confirmed survey number.']);
            }
            $record->fill($data);
            $duplicate = $household->residents()->when($record->exists, fn (Builder $query): Builder => $query->whereKeyNot($record->id));
            if ($duplicate->matchingPerson($record)->exists()) {
                throw ValidationException::withMessages(['first_name' => 'This household already has a resident with the same full name and birth date. Review the existing profile or add distinguishing details.']);
            }
            $record->save();

            return $record;
        }, 3);
    }
}
