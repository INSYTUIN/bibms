<?php

namespace App\Http\Controllers;

use App\EvacuationAttendance;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\EmergencyIncident;
use App\Models\HealthAppointment;
use App\Models\HealthRecord;
use App\Models\Household;
use App\Models\Purok;
use App\OperationsStatistics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request, OperationsStatistics $statistics, EvacuationAttendance $attendance): View|RedirectResponse
    {
        $user = $request->user();
        if ($user->can('access-portal')) {
            return redirect()->route('portal.index');
        }
        if ($user->role === 'pending' && $user->accessRequest()->exists()) {
            return redirect()->route('resident-access.status');
        }

        $overview = [
            'latestAnnouncements' => $user->can('view-announcements')
                ? Announcement::query()->visibleTo($user)->published()->with('images')->latest('published_at')->orderByDesc('id')->limit(3)->get()
                : collect(),
            'upcomingActivities' => $user->can('view-activities')
                ? Activity::upcoming()->orderBy('starts_at')->orderBy('id')->limit(5)->get()
                : collect(),
            'purokCount' => 0,
            'activeIncidentCount' => null,
            'healthRecordCount' => null,
            'financeAllocatedCents' => null,
            'financeAvailableCents' => null,
        ];

        if ($user->can('view-households')) {
            $overview += $this->purokStatistics($user->can('view-residents'));
            $overview['purokCount'] = $overview['householdsByPurok']->count();
        }

        if ($user->can('access-emergency')) {
            $statusCounts = $statistics->incidentStatusCounts();
            $overview['activeIncidentCount'] = (int) ($statusCounts['open'] ?? 0) + (int) ($statusCounts['responding'] ?? 0);
            $overview['incidentStatusCounts'] = $statusCounts;
            $overview['emergencyBreakdown'] = $statistics->emergencyBreakdown(EmergencyIncident::query());
            $overview['evacuationTotals'] = $attendance->overviewTotals();
            $overview['evacuationDaily'] = $attendance->dailyTotals();
        }

        if ($user->can('access-health')) {
            ['recordCount' => $recordCount, 'pendingCount' => $pendingCount, 'overdueCount' => $overdueCount] = $statistics->healthTotals();
            $overview['healthRecordCount'] = $recordCount;
            $overview['pendingHealthFollowUps'] = $pendingCount;
            $overview['overdueHealthFollowUps'] = $overdueCount;
            $overview['healthBreakdown'] = $statistics->healthBreakdown(HealthRecord::query());
            $overview['appointmentStatusCounts'] = HealthAppointment::query()->select('status as label')->selectRaw('COUNT(*) as total')
                ->groupBy('status')->orderByDesc('total')->orderBy('label')->toBase()->get();
        }

        if ($user->can('access-finance')) {
            $overview['financeYear'] = now('Asia/Manila')->year;
            $finance = $statistics->financeTotals($overview['financeYear']);
            $overview['financeAllocatedCents'] = $finance['allocated'];
            $overview['financeCollectionCents'] = $finance['collections'];
            $overview['financeExpenseCents'] = $finance['expenses'];
            $overview['financeAvailableCents'] = $finance['available'];
        }

        return view('home', $overview);
    }

    private function purokStatistics(bool $canViewResidents): array
    {
        $puroks = Purok::query()->select(['id', 'name'])
            ->withCount($canViewResidents ? ['households', 'residents'] : ['households'])
            ->get()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
        $householdsByPurok = $puroks->sortByDesc('households_count')->map(fn (Purok $purok): object => (object) [
            'label' => $purok->name,
            'total' => $purok->households_count,
            'url' => route('puroks.show', $purok),
        ]);
        $residentsByPurok = $canViewResidents
            ? $puroks->sortByDesc('residents_count')->map(fn (Purok $purok): object => (object) [
                'label' => $purok->name,
                'total' => $purok->residents_count,
                'url' => route('puroks.show', $purok),
            ])
            : collect();

        return [
            'householdCount' => (int) $puroks->sum('households_count'),
            'residentCount' => $canViewResidents ? (int) $puroks->sum('residents_count') : null,
            'emptyHouseholdCount' => Household::query()->doesntHave('residents')->count(),
            'householdsByPurok' => $householdsByPurok,
            'residentsByPurok' => $residentsByPurok,
        ];
    }
}
