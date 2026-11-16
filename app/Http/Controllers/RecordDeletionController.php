<?php

namespace App\Http\Controllers;

use App\DeleteRecords;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use JsonException;

class RecordDeletionController extends Controller
{
    public function review(Request $request, string $type, DeleteRecords $deletion): RedirectResponse
    {
        $deletion->definition($type);
        $data = $request->validate([
            'only_id' => ['nullable', 'integer', 'min:1'],
            'ids' => ['required_without:only_id', 'array', 'max:100'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);
        $ids = isset($data['only_id']) ? [(int) $data['only_id']] : array_map('intval', $data['ids']);
        sort($ids);
        $records = $deletion->records($type, $ids);
        $fingerprints = [];
        foreach ($records as $record) {
            $fingerprints[$record->id] = $deletion->fingerprint($record);
        }
        $token = Crypt::encryptString(json_encode([
            'type' => $type, 'ids' => $ids, 'fingerprints' => $fingerprints,
            'actor_id' => $request->user()->id, 'expires_at' => now()->addMinutes(10)->timestamp,
        ], JSON_THROW_ON_ERROR));

        $selectionId = (string) Str::uuid();
        Cache::put('record-deletion-review:'.$selectionId, $token, now()->addMinutes(10));

        return redirect()->route('deletions.show', ['type' => $type, 'selection' => $selectionId]);
    }

    public function show(Request $request, string $type, DeleteRecords $deletion): View|RedirectResponse
    {
        $definition = $deletion->definition($type);
        $selectionId = $request->query('selection');
        $token = is_string($selectionId) && Str::isUuid($selectionId) ? Cache::get('record-deletion-review:'.$selectionId) : null;
        if (! is_string($token)) {
            return redirect()->route($definition['route'])->withErrors(['ids' => 'This deletion review has expired. Select the records again.']);
        }
        $selection = $this->selection($token, $type, $request->user()->id);
        try {
            $records = $deletion->records($type, $selection['ids']);
        } catch (ValidationException $exception) {
            return redirect()->route($definition['route'])->withErrors($exception->errors());
        }
        $rows = [];
        $blocked = false;
        foreach ($records as $record) {
            $problems = $deletion->blockers($type, $record, $request->user());
            $blocked = $blocked || $problems !== [];
            $rows[] = ['id' => $record->id, 'label' => $deletion->label($type, $record), 'problems' => $problems];
            $selection['fingerprints'][$record->id] = $deletion->fingerprint($record);
        }
        $token = Crypt::encryptString(json_encode($selection, JSON_THROW_ON_ERROR));

        return view('deletions.review', compact('type', 'definition', 'rows', 'blocked', 'token'));
    }

    public function destroy(Request $request, string $type, DeleteRecords $deletion): RedirectResponse
    {
        $definition = $deletion->definition($type);
        $data = $request->validate([
            'deletion_token' => ['required', 'string', 'max:65536'],
            'password' => ['required', 'string', 'max:255'],
            'confirm_delete' => ['accepted'],
        ]);
        $selection = $this->selection($data['deletion_token'], $type, $request->user()->id);
        try {
            $count = $deletion->delete($type, $selection['ids'], $request->user(), $data['password'], $selection['fingerprints']);
        } catch (QueryException $exception) {
            Log::warning('Record deletion rolled back.', ['type' => $type, 'actor_id' => $request->user()->id, 'exception' => $exception::class]);
            throw ValidationException::withMessages(['ids' => 'The selected records could not be deleted because they are linked to other data or the database is unavailable. Nothing was deleted.']);
        }

        return redirect()->route($definition['route'])->with('success', 'Deleted '.$count.' '.($count === 1 ? 'record' : 'records').' from '.strtolower($definition['label']).'.');
    }

    /** @return array{type: string, ids: list<int>, fingerprints: array<int, string>, actor_id: int, expires_at: int} */
    private function selection(string $token, string $type, int $actorId): array
    {
        try {
            $selection = json_decode(Crypt::decryptString($token), true, 16, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            abort(422, 'The deletion confirmation is invalid. Select the records again.');
        }
        abort_unless(is_array($selection) && ($selection['type'] ?? null) === $type
            && ($selection['actor_id'] ?? null) === $actorId && is_int($selection['expires_at'] ?? null)
            && $selection['expires_at'] > now()->timestamp && is_array($selection['ids'] ?? null)
            && count($selection['ids']) >= 1 && count($selection['ids']) <= 100
            && is_array($selection['fingerprints'] ?? null), 422, 'This deletion confirmation has expired or belongs to another selection. Select the records again.');
        foreach ($selection['ids'] as $id) {
            abort_unless(is_int($id) && $id > 0 && is_string($selection['fingerprints'][$id] ?? null), 422);
        }

        return $selection;
    }
}
