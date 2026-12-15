<?php

namespace App\Http\Controllers;

use App\Models\Household;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HouseholdOptionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $households = Household::query()->with('purok:id,name')->whereNotNull('household_no')->matching($filters['q'] ?? '')
            ->byHouseNumber()->limit(21)->get(['id', 'household_no', 'purok_id']);

        return response()->json([
            'households' => $households->take(20)->map(fn (Household $household): array => [
                'id' => $household->id, 'label' => $household->option_label, 'purok' => $household->purok->name,
            ])->values(),
            'has_more' => $households->count() > 20,
        ]);
    }
}
