<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\Resident;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class HouseholdController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'purok' => ['nullable', 'string', 'max:100', 'exists:households,purok'],
            'members' => ['nullable', Rule::in(['with', 'without'])],
        ]);
        $search = trim($filters['q'] ?? '');
        $purok = $filters['purok'] ?? '';
        $memberFilter = $filters['members'] ?? '';
        $query = Household::query()->withCount('residents');

        if ($purok !== '') {
            $query->where('purok', $purok);
        }
        if ($memberFilter === 'with') {
            $query->has('residents');
        } elseif ($memberFilter === 'without') {
            $query->doesntHave('residents');
        }
        foreach (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $query->where(function (Builder $household) use ($term): void {
                $household->whereLike('household_no', '%'.$term.'%')
                    ->orWhereLike('purok', '%'.$term.'%')
                    ->orWhereLike('address', '%'.$term.'%')
                    ->orWhereLike('contact_phone', '%'.$term.'%')
                    ->orWhereHas('residents', function (Builder $resident) use ($term): void {
                        $resident->whereLike('first_name', '%'.$term.'%')
                            ->orWhereLike('middle_name', '%'.$term.'%')
                            ->orWhereLike('last_name', '%'.$term.'%')
                            ->orWhereLike('suffix', '%'.$term.'%');
                    });
            });
        }

        $households = $query->orderBy('household_no')->orderBy('id')->paginate(10)->withQueryString();
        $puroks = Household::query()->select('purok')->distinct()->orderBy('purok')->pluck('purok');
        $householdCount = Household::query()->count();
        $residentCount = Resident::query()->count();
        $withoutResidentsCount = Household::query()->doesntHave('residents')->count();

        return view('households.index', compact('households', 'search', 'purok', 'memberFilter', 'puroks', 'householdCount', 'residentCount', 'withoutResidentsCount'));
    }

    public function show(Household $household): View
    {
        $today = now('Asia/Manila')->startOfDay();
        $adultBirthday = $today->copy()->subYearsNoOverflow(18)->toDateString();
        $seniorBirthday = $today->copy()->subYearsNoOverflow(60)->toDateString();
        $household->loadCount([
            'residents',
            'residents as minors_count' => fn (Builder $query): Builder => $query->whereDate('birth_date', '>', $adultBirthday)->whereDate('birth_date', '<=', $today->toDateString()),
            'residents as seniors_count' => fn (Builder $query): Builder => $query->whereDate('birth_date', '<=', $seniorBirthday),
        ]);
        $residents = $household->residents()->orderBy('last_name')->orderBy('first_name')->orderBy('id')->paginate(10);

        return view('households.show', compact('household', 'residents', 'today'));
    }

    public function create(): View
    {
        return view('households.create', ['household' => new Household]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);
        try {
            Household::create($data);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['household_no' => 'The household no has already been taken.']);
        }

        return redirect()->route('households.index')->with('success', 'Household added successfully.');
    }

    public function edit(Household $household): View
    {
        return view('households.edit', compact('household'));
    }

    public function update(Request $request, Household $household): RedirectResponse
    {
        $data = $this->validatedData($request, $household);
        try {
            $household->update($data);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['household_no' => 'The household no has already been taken.']);
        }

        return redirect()->route('households.show', $household)->with('success', 'Household updated successfully.');
    }

    /** @return array{household_no: string, purok: string, address: string, contact_phone?: ?string} */
    private function validatedData(Request $request, ?Household $household = null): array
    {
        return $request->validate([
            'household_no' => ['required', 'string', 'max:30', Rule::unique('households', 'household_no')->ignore($household)],
            'purok' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
        ]);
    }
}
