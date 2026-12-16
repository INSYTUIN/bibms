<?php

namespace App;

use App\Models\Budget;
use App\Models\EmergencyIncident;
use App\Models\FinanceTransaction;
use App\Models\HealthRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class OperationsStatistics
{
    /** @return array{purokCounts: Collection, categoryCounts: Collection} */
    public function emergencyBreakdown(Builder $query): array
    {
        $purokCounts = DB::query()->fromSub((clone $query)->select('household_id')->toBase(), 'matching_incidents')
            ->leftJoin('households', 'households.id', '=', 'matching_incidents.household_id')
            ->leftJoin('puroks', 'puroks.id', '=', 'households.purok_id')
            ->select('puroks.name as label')->selectRaw('COUNT(*) as total')
            ->groupBy('puroks.id', 'puroks.name')->orderByDesc('total')->orderBy('label')->get();
        $categoryCounts = (clone $query)->toBase()->select('category as label')->selectRaw('COUNT(*) as total')
            ->groupBy('category')->orderByDesc('total')->orderBy('label')->get();

        return compact('purokCounts', 'categoryCounts');
    }

    /** @return array{purokCounts: Collection, serviceCounts: Collection} */
    public function healthBreakdown(Builder $query): array
    {
        $purokCounts = DB::query()->fromSub((clone $query)->select('resident_id')->toBase(), 'matching_visits')
            ->leftJoin('residents', 'residents.id', '=', 'matching_visits.resident_id')
            ->leftJoin('households', 'households.id', '=', 'residents.household_id')
            ->leftJoin('puroks', 'puroks.id', '=', 'households.purok_id')
            ->select('puroks.name as label')->selectRaw('COUNT(*) as total')
            ->groupBy('puroks.id', 'puroks.name')->orderByDesc('total')->orderBy('label')->get();
        $serviceCounts = (clone $query)->toBase()->select('service_type as label')->selectRaw('COUNT(*) as total')
            ->groupBy('service_type')->orderByDesc('total')->orderBy('label')->get();

        return compact('purokCounts', 'serviceCounts');
    }

    public function incidentStatusCounts(): Collection
    {
        return EmergencyIncident::query()->select('status')->selectRaw('COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
    }

    /** @return array{recordCount: int, pendingCount: int, overdueCount: int} */
    public function healthTotals(): array
    {
        $followUps = HealthRecord::pendingFollowUps();

        return [
            'recordCount' => HealthRecord::count(),
            'pendingCount' => $followUps->count(),
            'overdueCount' => $followUps->where('follow_up_on', '<', now('Asia/Manila')->toDateString())->count(),
        ];
    }

    /** @return array{allocated: int, collections: int, expenses: int, available: int} */
    public function financeTotals(int $year): array
    {
        $allocated = (int) Budget::query()->where('fiscal_year', $year)->sum('allocated_cents');
        $collections = (int) FinanceTransaction::posted()->forYear($year)->where('type', 'income')->sum('amount_cents');
        $expenses = (int) FinanceTransaction::postedExpenses()->forYear($year)->sum('amount_cents');
        $available = $allocated - $expenses;

        return compact('allocated', 'collections', 'expenses', 'available');
    }
}
