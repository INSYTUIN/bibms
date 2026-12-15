<?php

namespace App\Http\Controllers;

use App\EvacuationAttendance;
use App\Models\EvacuationCenter;
use App\Models\EvacuationStay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PortalEvacuationController extends Controller
{
    public function index(Request $request): View
    {
        $centers = EvacuationCenter::query()->withCount('occupants')->orderByDesc('is_open')->orderBy('name')->get();
        $stay = EvacuationStay::query()->where('active_resident_id', $request->user()->resident_id)->with('evacuationCenter')->first();

        return view('portal.evacuations', compact('centers', 'stay'));
    }

    public function review(Request $request, EvacuationAttendance $attendance): View|RedirectResponse
    {
        $code = $request->query('code');
        $scan = is_string($code) && strlen($code) <= 60 ? $attendance->resolve($code) : null;
        if ($scan === null) {
            return $this->invalidCode();
        }

        return view('portal.evacuation-review', $scan);
    }

    public function record(Request $request, EvacuationAttendance $attendance): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:60']]);
        $scan = $attendance->resolve($data['code']);
        if ($scan === null) {
            return $this->invalidCode();
        }
        $residentId = $request->user()->resident_id;
        $message = $attendance->record($scan['center']->id, $residentId, $scan['action'], $request->user()->id, $scan['code']);

        return redirect()->route('portal.evacuations.index')->with('success', $message);
    }

    private function invalidCode(): RedirectResponse
    {
        return redirect()->route('portal.evacuations.index')->withErrors(['code' => 'This attendance code is unavailable. Check the sign at the center or ask staff for the current code.']);
    }
}
