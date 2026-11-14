<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Budget;
use App\Models\EmergencyIncident;
use App\Models\FinanceTransaction;
use App\Models\HealthRecord;
use App\Models\Household;
use App\Models\Resident;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show the application dashboard.
     *
     * @return Renderable
     */
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->user()->can('access-portal')) {
            return redirect()->route('portal.index');
        }
        if ($request->user()->role === 'pending' && $request->user()->accessRequest()->exists()) {
            return redirect()->route('resident-access.status');
        }

        $latestAnnouncements = $request->user()->can('view-announcements')
            ? Announcement::query()->visibleTo($request->user())->published()->with('images')->latest('published_at')->orderByDesc('id')->limit(3)->get()
            : collect();
        $upcomingActivities = $request->user()->can('view-activities')
            ? Activity::upcoming()->orderBy('starts_at')->orderBy('id')->limit(5)->get()
            : collect();
        $financeYear = now('Asia/Manila')->year;
        $financeAllocatedCents = $request->user()->can('access-finance') ? (int) Budget::query()->where('fiscal_year', $financeYear)->sum('allocated_cents') : null;
        $financeExpenseCents = $request->user()->can('access-finance') ? (int) FinanceTransaction::postedExpenses()->forYear($financeYear)->sum('amount_cents') : null;
        $financeAvailableCents = $financeAllocatedCents === null ? null : $financeAllocatedCents - $financeExpenseCents;
        $healthRecordCount = $request->user()->can('access-health') ? HealthRecord::count() : null;
        $pendingHealthFollowUps = $request->user()->can('access-health') ? HealthRecord::pendingFollowUps()->count() : null;
        $activeIncidentCount = $request->user()->can('access-emergency') ? EmergencyIncident::query()->whereIn('status', ['open', 'responding'])->count() : null;
        $canViewHouseholds = $request->user()->can('view-households');
        $residentCount = $request->user()->can('view-residents') ? Resident::count() : null;
        $householdCount = $canViewHouseholds ? Household::count() : null;
        $householdsByPurok = $canViewHouseholds
            ? Household::query()->select('purok')->selectRaw('COUNT(*) as total')
                ->groupBy('purok')->orderBy('purok')->get()
            : collect();
        $purokCount = $householdsByPurok->count();
        $largestPurokCount = max(1, (int) $householdsByPurok->max('total'));

        return view('home', compact('latestAnnouncements', 'upcomingActivities', 'financeYear', 'financeAllocatedCents', 'financeAvailableCents', 'healthRecordCount', 'pendingHealthFollowUps', 'activeIncidentCount', 'residentCount', 'householdCount', 'householdsByPurok', 'purokCount', 'largestPurokCount'));
    }
}
