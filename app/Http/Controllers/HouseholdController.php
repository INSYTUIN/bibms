<?php

namespace App\Http\Controllers;

use App\Models\Household;
use Illuminate\Http\Request;

class HouseholdController extends Controller
{
    public function index()
    {
        $households = Household::withCount('residents')->orderBy('household_no')
            ->paginate(10);

        return view('households.index', compact('households'));
    }

    public function create()
    {
        return view('households.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'household_no' => [
                'required',
                'string',
                'max:30',
                'unique:households,household_no',
            ],
            'purok' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
        ]);

        Household::create($validated);

        return redirect()
            ->route('households.index')
            ->with('success', 'Household added successfully.');
    }
}
