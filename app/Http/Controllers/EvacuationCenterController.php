<?php

namespace App\Http\Controllers;

use App\EvacuationAttendance;
use App\Models\EvacuationCenter;
use App\Models\EvacuationStay;
use App\RecordDateRange;
use App\RecordOrder;
use App\RegistrationQrCode;
use App\RegistryId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EvacuationCenterController extends Controller
{
    public function index(Request $request, EvacuationAttendance $attendance): View
    {
        $order = new RecordOrder([
            'open_first' => ['Open centers first', ['is_open' => 'desc', 'name' => 'asc', 'id' => 'asc']],
            'name' => ['Center name A–Z', ['name' => 'asc', 'id' => 'asc']],
            'most_occupants' => ['Most evacuees inside', ['occupants_count' => 'desc', 'name' => 'asc', 'id' => 'asc']],
            'capacity' => ['Highest capacity', ['capacity' => 'desc', 'name' => 'asc', 'id' => 'asc']],
        ]);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['open', 'closed'])],
            'occupancy' => ['nullable', Rule::in(['occupied', 'empty'])],
            'sort' => ['nullable', $order->rule()],
        ]);
        $search = trim($filters['q'] ?? '');
        $query = EvacuationCenter::query()->withCount('occupants');
        if ($search !== '') {
            $query->where(function (Builder $center) use ($search): void {
                $center->whereLike('name', '%'.$search.'%')->orWhereLike('address', '%'.$search.'%');
                if ($id = RegistryId::parse($search, 'EV')) {
                    $center->orWhereKey($id);
                }
            });
        }
        if (isset($filters['status'])) {
            $query->where('is_open', $filters['status'] === 'open');
        }
        match ($filters['occupancy'] ?? null) {
            'occupied' => $query->has('occupants'),
            'empty' => $query->doesntHave('occupants'),
            default => null,
        };
        $centers = $order->apply($query, $filters['sort'] ?? null)->paginate(15)->withQueryString();
        $totals = [
            'Open centers' => EvacuationCenter::where('is_open', true)->count(),
            'Current evacuees' => EvacuationStay::whereNull('checked_out_at')->count(),
        ];
        $daily = $attendance->dailyTotals();

        return view('evacuations.index', compact('centers', 'totals', 'daily', 'search', 'order', 'filters'));
    }

    public function create(): View
    {
        return view('evacuations.form', ['center' => new EvacuationCenter]);
    }

    public function store(Request $request): RedirectResponse
    {
        $center = EvacuationCenter::create($this->validatedDetails($request));

        return redirect()->route('evacuations.show', $center)->with('success', 'Evacuation center registered.');
    }

    public function show(Request $request, EvacuationCenter $evacuation, EvacuationAttendance $attendance): View
    {
        $center = $evacuation->loadCount('occupants');
        $order = new RecordOrder([
            'inside_first' => ['Evacuees inside first', ['checked_in_at' => 'desc', 'id' => 'desc']],
            'newest' => ['Latest check-in', ['checked_in_at' => 'desc', 'id' => 'desc']],
            'oldest' => ['Earliest check-in', ['checked_in_at' => 'asc', 'id' => 'asc']],
        ]);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['inside', 'departed'])],
            'sort' => ['nullable', $order->rule()],
            ...RecordDateRange::rules($request),
        ]);
        $search = trim($filters['q'] ?? '');
        $query = $center->stays()->getQuery()->with('resident');
        foreach (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $query->whereHas('resident', fn (Builder $resident): Builder => $resident->matchingNameOrId($term));
        }
        match ($filters['status'] ?? null) {
            'inside' => $query->whereNull('checked_out_at'),
            'departed' => $query->whereNotNull('checked_out_at'),
            default => null,
        };
        RecordDateRange::apply($query, 'checked_in_at', $filters, utcTimestamp: true);
        if (($filters['sort'] ?? 'inside_first') === 'inside_first') {
            $query->orderByRaw('CASE WHEN checked_out_at IS NULL THEN 0 ELSE 1 END');
        }
        $stays = $order->apply($query, $filters['sort'] ?? null)->paginate(20)->withQueryString()->fragment('attendance-log');
        $daily = $attendance->dailyTotals($center);
        $codes = [];
        foreach (['in' => 'Check in', 'out' => 'Sign out'] as $action => $label) {
            $code = $attendance->code($center, $action);
            $url = route('portal.evacuations.review', ['code' => $code]);
            $origin = config('app.portal_registration_origin');
            if (filled($origin) && in_array($request->getHost(), ['localhost', '127.0.0.1', '::1', '[::1]'], true)) {
                $url = rtrim($origin, '/').route('portal.evacuations.review', ['code' => $code], absolute: false);
            }
            $codes[$action] = ['label' => $label, 'code' => $code, 'qr' => RegistrationQrCode::image($url, optimizeMask: true)];
        }

        return view('evacuations.show', compact('center', 'stays', 'daily', 'codes', 'search', 'order', 'filters'));
    }

    public function edit(EvacuationCenter $evacuation): View
    {
        return view('evacuations.form', ['center' => $evacuation]);
    }

    public function update(Request $request, EvacuationCenter $evacuation): RedirectResponse
    {
        $evacuation->update($this->validatedDetails($request));

        return redirect()->route('evacuations.show', $evacuation)->with('success', 'Evacuation center updated.');
    }

    public function rotate(EvacuationCenter $evacuation): RedirectResponse
    {
        $evacuation->rotateAttendanceKey();
        $evacuation->save();

        return redirect()->route('evacuations.show', $evacuation)->with('success', 'New codes are ready. Replace the signs at the center.');
    }

    public function record(Request $request, EvacuationCenter $evacuation, EvacuationAttendance $attendance): RedirectResponse
    {
        $data = $request->validate([
            'resident_reference' => ['required', 'string', 'max:24'],
            'action' => ['required', Rule::in(['in', 'out'])],
        ]);
        $resident = RegistryId::parse($data['resident_reference'], 'RES');
        if ($resident === null) {
            throw ValidationException::withMessages(['resident_reference' => 'Enter the resident ID from the register, such as RES-000001.']);
        }

        $message = $attendance->record($evacuation->id, $resident, $data['action'], $request->user()->id);

        return redirect()->route('evacuations.show', $evacuation)->with('success', $message);
    }

    /** @return array{name: string, address: string, latitude: float|string, longitude: float|string, capacity?: int|null, is_open: bool} */
    private function validatedDetails(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'address' => ['required', 'string', 'max:255'],
            'latitude' => ['bail', 'required', 'numeric', 'between:-85.051129,85.051129'],
            'longitude' => ['bail', 'required', 'numeric', 'between:-180,180'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'is_open' => ['required', 'boolean'],
        ]);
    }
}
