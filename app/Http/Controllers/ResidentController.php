<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\Resident;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ResidentController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'household_id' => ['nullable', 'integer', 'exists:households,id'],
        ]);
        $search = trim($filters['q'] ?? '');
        $householdId = $filters['household_id'] ?? null;
        $query = Resident::query()->with('household');

        if ($householdId !== null) {
            $query->where('household_id', $householdId);
        }

        foreach (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $query->where(function (Builder $query) use ($term): void {
                $query->whereLike('first_name', '%'.$term.'%')
                    ->orWhereLike('middle_name', '%'.$term.'%')
                    ->orWhereLike('last_name', '%'.$term.'%')
                    ->orWhereLike('suffix', '%'.$term.'%')
                    ->orWhereHas('household', fn (Builder $household): Builder => $household->whereLike('household_no', '%'.$term.'%'));
            });
        }

        $residents = $query->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->paginate(10)->withQueryString();
        $households = Household::query()->orderBy('household_no')->get(['id', 'household_no', 'purok']);

        return view('residents.index', compact('residents', 'households', 'search', 'householdId'));
    }

    public function create(Request $request): View
    {
        $selection = $request->validate(['household_id' => ['nullable', 'integer', 'exists:households,id']]);

        return view('residents.create', [
            'resident' => new Resident(['household_id' => $selection['household_id'] ?? null]),
            'households' => Household::query()->orderBy('household_no')->get(['id', 'household_no', 'purok']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $resident = Resident::create($this->validatedData($request));

        return redirect()->route('residents.show', $resident)->with('success', 'Resident registered successfully.');
    }

    public function show(Resident $resident): View
    {
        $resident->load(['household', 'account']);

        return view('residents.show', compact('resident'));
    }

    public function edit(Resident $resident): View
    {
        return view('residents.edit', [
            'resident' => $resident,
            'households' => Household::query()->orderBy('household_no')->get(['id', 'household_no', 'purok']),
        ]);
    }

    public function update(Request $request, Resident $resident): RedirectResponse
    {
        $resident->update($this->validatedData($request));

        return redirect()->route('residents.show', $resident)->with('success', 'Resident updated successfully.');
    }

    /** @return array<string, mixed> */
    private function validatedData(Request $request): array
    {
        return $request->validate([
            'household_id' => ['required', 'integer', 'exists:households,id'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:20'],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'sex' => ['nullable', Rule::in(Resident::SEX_OPTIONS)],
            'civil_status' => ['nullable', Rule::in(Resident::CIVIL_STATUS_OPTIONS)],
            'contact_phone' => ['nullable', 'string', 'max:30'],
        ], [], ['household_id' => 'household', 'birth_date' => 'date of birth']);
    }
}
