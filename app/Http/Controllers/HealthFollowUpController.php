<?php

namespace App\Http\Controllers;

use App\Models\HealthRecord;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HealthFollowUpController extends Controller
{
    public function update(Request $request, HealthRecord $record): RedirectResponse
    {
        $data = $request->validate([
            'follow_up_status' => ['required', Rule::in(['pending', 'completed', 'cancelled'])],
            'follow_up_notes' => ['required', 'string', 'max:3000'],
            'expected_version' => ['required', 'integer', 'min:1'],
        ]);
        DB::transaction(function () use ($request, $record, $data): void {
            $entry = HealthRecord::query()->lockForUpdate()->findOrFail($record->id);
            if ($entry->version !== (int) $data['expected_version']) {
                throw ValidationException::withMessages(['expected_version' => 'This health record changed. Review the latest version before saving.']);
            }
            if ($entry->follow_up_on === null) {
                throw ValidationException::withMessages(['follow_up_status' => 'Schedule a follow-up date by editing the visit first.']);
            }
            if ($data['follow_up_status'] === 'completed' && $entry->follow_up_status !== 'completed') {
                $entry->follow_up_completed_at = now();
            } elseif ($data['follow_up_status'] !== 'completed') {
                $entry->follow_up_completed_at = null;
            }
            $entry->follow_up_status = $data['follow_up_status'];
            $entry->updated_by = $request->user()->id;
            $entry->version++;
            $entry->save();
            $entry->logUpdate($request->user(), 'follow_up', $data['follow_up_notes']);
        }, 3);

        return redirect()->route('health.show', $record)->with('success', 'Follow-up updated successfully.');
    }
}
