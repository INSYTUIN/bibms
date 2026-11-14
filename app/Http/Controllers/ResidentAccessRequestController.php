<?php

namespace App\Http\Controllers;

use App\Models\Resident;
use App\Models\ResidentAccessRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ResidentAccessRequestController extends Controller
{
    public function index(): View
    {
        $requests = ResidentAccessRequest::query()->with('user')->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->latest('id')->paginate(15);

        return view('resident-access.index', compact('requests'));
    }

    public function show(ResidentAccessRequest $accessRequest): View
    {
        $accessRequest->load('user');
        $residents = Resident::query()->whereDoesntHave('account')->with('household')->orderBy('last_name')->orderBy('first_name')->get();

        return view('resident-access.show', compact('accessRequest', 'residents'));
    }

    public function update(Request $request, ResidentAccessRequest $accessRequest): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'declined'])],
            'resident_id' => ['exclude_unless:decision,approved', 'required', 'integer', 'exists:residents,id'],
            'review_message' => ['required', 'string', 'max:2000'],
        ]);
        DB::transaction(function () use ($request, $accessRequest, $data): void {
            $admin = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($admin->role === 'admin', 403);
            $resident = $data['decision'] === 'approved' ? Resident::query()->lockForUpdate()->findOrFail($data['resident_id']) : null;
            $review = ResidentAccessRequest::query()->lockForUpdate()->findOrFail($accessRequest->id);
            $account = User::query()->lockForUpdate()->findOrFail($review->user_id);
            if ($review->status !== 'pending' || $account->role !== 'pending' || $account->resident_id !== null) {
                throw ValidationException::withMessages(['decision' => 'This account request has already been reviewed.']);
            }
            if ($resident) {
                if ($resident->account()->exists()) {
                    throw ValidationException::withMessages(['resident_id' => 'This resident already has an account.']);
                }
                $account->resident_id = $resident->id;
                $account->role = 'resident';
                $account->save();
            }
            $review->status = $data['decision'];
            $review->review_message = $data['review_message'];
            $review->reviewed_at = now();
            $review->reviewed_by = $admin->id;
            $review->save();
        }, 3);

        return redirect()->route('resident-access.show', $accessRequest)->with('success', 'Resident account request reviewed.');
    }
}
