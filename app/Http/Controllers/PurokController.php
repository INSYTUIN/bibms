<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\Purok;
use App\Models\Resident;
use App\RecordOrder;
use App\RegistryId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PurokController extends Controller
{
    public function index(Request $request): View
    {
        $order = new RecordOrder([
            'name' => ['Purok name A–Z', ['name' => 'asc', 'id' => 'asc']],
            'most_residents' => ['Most residents', ['residents_count' => 'desc', 'name' => 'asc', 'id' => 'asc']],
            'fewest_residents' => ['Fewest residents', ['residents_count' => 'asc', 'name' => 'asc', 'id' => 'asc']],
            'most_households' => ['Most households', ['households_count' => 'desc', 'name' => 'asc', 'id' => 'asc']],
            'fewest_households' => ['Fewest households', ['households_count' => 'asc', 'name' => 'asc', 'id' => 'asc']],
        ]);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'households' => ['nullable', Rule::in(['with', 'without'])],
            'sort' => ['nullable', $order->rule()],
        ]);
        $search = trim($filters['q'] ?? '');
        $query = Purok::query()->withCount(['households', 'residents'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $purok) use ($search): void {
                    $purok->whereLike('name', '%'.$search.'%')->orWhereLike('leader_name', '%'.$search.'%');
                    if ($id = RegistryId::parse($search, 'PRK')) {
                        $purok->orWhereKey($id);
                    }
                });
            });
        match ($filters['households'] ?? null) {
            'with' => $query->has('households'),
            'without' => $query->doesntHave('households'),
            default => null,
        };
        $puroks = $order->apply($query, $filters['sort'] ?? null)->paginate(12)->withQueryString();
        $rankings = [];
        foreach (['residents' => 'Most registered residents', 'households' => 'Most registered households'] as $relation => $label) {
            $rankings[$relation] = [
                'label' => $label,
                'puroks' => $order->apply(Purok::query()->has($relation)->withCount($relation), 'most_'.$relation)->limit(5)->get(),
            ];
        }

        return view('puroks.index', [
            'puroks' => $puroks, 'search' => $search, 'filters' => $filters, 'order' => $order,
            'rankings' => $rankings, 'purokCount' => Purok::count(),
            'householdCount' => Household::count(), 'residentCount' => Resident::count(),
            'emptyHouseholds' => Household::query()->doesntHave('residents')->count(),
            'reviewCount' => Household::query()->whereNull('household_no')->count(),
        ]);
    }

    public function show(Request $request, Purok $purok): View
    {
        $order = Household::registerOrder();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', $order->rule()],
        ]);
        $search = trim($filters['q'] ?? '');
        $purok->loadCount(['households', 'residents']);
        $query = $purok->households()->getQuery()->with('househead')->withCount('residents')->matching($search);
        $households = $order->apply($query, $filters['sort'] ?? null)->paginate(10)->withQueryString();

        return view('puroks.show', compact('purok', 'households', 'search', 'order', 'filters'));
    }

    public function create(): View
    {
        return view('puroks.form', ['purok' => new Purok]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Purok);
    }

    public function edit(Purok $purok): View
    {
        return view('puroks.form', compact('purok'));
    }

    public function update(Request $request, Purok $purok): RedirectResponse
    {
        return $this->save($request, $purok);
    }

    private function save(Request $request, Purok $purok): RedirectResponse
    {
        if (is_string($request->input('name'))) {
            $request->merge(['name' => RegistryId::purokName($request->input('name'))]);
        }
        $data = $request->validate([
            'name' => ['bail', 'required', 'string', 'max:100', 'regex:/[\pL\pN]/u', 'not_regex:/^PRK-\d+$/iD'],
            'leader_name' => ['nullable', 'string', 'max:150'],
            'contact_phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?(?=.*[0-9])[0-9 ()-]+$/D'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], ['name.not_regex' => 'Enter the purok name. Its ID is assigned automatically.']);

        try {
            $saved = DB::transaction(function () use ($purok, $data): Purok {
                $record = $purok->exists ? Purok::query()->lockForUpdate()->findOrFail($purok->id) : new Purok;
                $record->fill($data)->save();

                return $record;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'That purok is already registered. Open it from the Puroks dashboard.']);
        }

        return redirect()->route('puroks.show', $saved)->with('success', $purok->exists ? 'Purok updated.' : 'Purok registered. You can now add households.');
    }
}
