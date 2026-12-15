<?php

namespace App;

use App\Models\Activity;
use App\Models\Announcement;
use App\Models\BarangayProject;
use App\Models\Budget;
use App\Models\Conversation;
use App\Models\DataImport;
use App\Models\DataImportItem;
use App\Models\EmergencyIncident;
use App\Models\FinanceTransaction;
use App\Models\HealthAppointment;
use App\Models\HealthRecord;
use App\Models\Household;
use App\Models\MessageBroadcast;
use App\Models\MessageBroadcastRecipient;
use App\Models\Purok;
use App\Models\RecordDeletion;
use App\Models\Resident;
use App\Models\ResidentAccessRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DeleteRecords
{
    public const TYPES = [
        'puroks' => ['model' => Purok::class, 'label' => 'Puroks', 'route' => 'puroks.index', 'warning' => 'Only empty puroks can be deleted. All households and residents must be retained or reassigned first.'],
        'households' => ['model' => Household::class, 'label' => 'Households', 'route' => 'households.index', 'warning' => 'Households cannot be deleted while residents or incidents are linked to them.'],
        'residents' => ['model' => Resident::class, 'label' => 'Residents', 'route' => 'residents.index', 'warning' => 'Resident profiles cannot be deleted while login accounts, health visits, or appointments are linked to them.'],
        'emergency' => ['model' => EmergencyIncident::class, 'label' => 'Emergency incidents', 'route' => 'emergency.index', 'warning' => 'Deleting an incident permanently removes its response history and resident messages.'],
        'health' => ['model' => HealthRecord::class, 'label' => 'Health records', 'route' => 'health.index', 'warning' => 'Deleting health records permanently removes their notes, follow-ups, and update history.'],
        'budgets' => ['model' => Budget::class, 'label' => 'Budget allocations', 'route' => 'finance.budgets.index', 'warning' => 'Budgets with active ledger entries or projects cannot be deleted. Deleted budgets leave the register; their audit history and reserved budget names remain.'],
        'finance' => ['model' => FinanceTransaction::class, 'label' => 'Finance ledger entries', 'route' => 'finance.transactions.index', 'warning' => 'Deleting ledger entries changes financial reports and remaining budget balances. Entries leave the active ledger; their original details and audit history are retained.'],
        'projects' => ['model' => BarangayProject::class, 'label' => 'Barangay projects', 'route' => 'projects.index', 'warning' => 'Deleted projects will no longer appear in the resident portal. Their budget allocations and ledger entries remain.'],
        'appointments' => ['model' => HealthAppointment::class, 'label' => 'Health appointments', 'route' => 'appointments.index', 'warning' => 'Deleting appointments permanently removes their replies and scheduling history, including the resident portal copy.'],
        'users' => ['model' => User::class, 'label' => 'User accounts', 'route' => 'users.index', 'warning' => 'Deleted accounts lose login access. You cannot delete your own account or an account with linked appointments, registration requests, or import history.'],
        'access_requests' => ['model' => ResidentAccessRequest::class, 'label' => 'Resident registration requests', 'route' => 'resident-access.index', 'warning' => 'Deleting a registration request removes its verification details. The login account and resident profile remain.'],
        'announcements' => ['model' => Announcement::class, 'label' => 'Announcements', 'route' => 'announcements.index', 'warning' => 'Deleted announcements and their attached images become unavailable to staff and residents.'],
        'activities' => ['model' => Activity::class, 'label' => 'Community activities', 'route' => 'activities.index', 'warning' => 'Deleted activities are removed from community schedules and the resident portal.'],
    ];

    public function definition(string $type): array
    {
        abort_unless(isset(self::TYPES[$type]), 404);

        return self::TYPES[$type];
    }

    /** @param list<int> $ids */
    public function records(string $type, array $ids, bool $lock = false): Collection
    {
        $model = $this->definition($type)['model'];
        $query = $model::query()->whereKey($ids)->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }
        $records = $query->get();
        if ($records->count() !== count($ids)) {
            throw ValidationException::withMessages(['ids' => 'The selection changed or contains unavailable records. Return to the register and select the records again.']);
        }

        return $records;
    }

    public function fingerprint(Model $record): string
    {
        $attributes = $record->getRawOriginal();
        ksort($attributes);

        return hash('sha256', json_encode($attributes, JSON_THROW_ON_ERROR));
    }

    public function label(string $type, Model $record): string
    {
        return match ($type) {
            'puroks' => $record->reference.' · '.$record->name,
            'households' => $record->number_label,
            'residents' => $record->reference.' · '.$record->full_name,
            'health', 'emergency', 'appointments' => $record->reference,
            'budgets', 'users' => $record->name,
            'finance' => $record->reference.' · '.$record->description,
            'access_requests' => 'Registration request #'.$record->id,
            default => $record->title,
        };
    }

    /** @return list<string> */
    public function blockers(string $type, Model $record, User $actor): array
    {
        $reasons = [];
        if ($type === 'puroks' && $record->households()->exists()) {
            $reasons[] = 'This purok still contains households. Reassign them before deleting it.';
        }
        if ($type === 'households') {
            if ($record->residents()->exists()) {
                $reasons[] = 'Move or delete the linked residents first.';
            }
            if (EmergencyIncident::query()->where('household_id', $record->id)->exists()) {
                $reasons[] = 'Remove or unlink the associated emergency incidents first.';
            }
        }
        if ($type === 'residents') {
            if (User::query()->where('resident_id', $record->id)->exists()) {
                $reasons[] = 'Remove the linked resident login account first.';
            }
            if ($record->healthRecords()->exists() || HealthAppointment::query()->where('resident_id', $record->id)->exists()) {
                $reasons[] = 'Remove the linked health records and appointments first.';
            }
            if ($record->evacuationStays()->exists()) {
                $reasons[] = 'This resident has evacuation attendance history and must be retained.';
            }
        }
        if ($type === 'budgets' && ($record->transactions()->exists() || BarangayProject::query()->where('budget_id', $record->id)->exists())) {
            $reasons[] = 'Remove the linked ledger entries and projects first.';
        }
        if ($type === 'users') {
            if (Conversation::query()->forUser($record)->exists()
                || MessageBroadcast::query()->where('sender_id', $record->id)->exists()
                || MessageBroadcastRecipient::query()->where('user_id', $record->id)->exists()) {
                $reasons[] = 'This account has messaging history and must be retained. Set staff access to pending to disable login access to protected modules.';
            }
            if ($record->is($actor)) {
                $reasons[] = 'You cannot delete the account you are currently using.';
            }
            if (HealthAppointment::query()->where('user_id', $record->id)->exists()
                || ResidentAccessRequest::query()->where('user_id', $record->id)->exists()
                || DataImport::query()->where('user_id', $record->id)->exists()) {
                $reasons[] = 'This account has linked appointments, registration requests, or import history. Resolve those records before deleting the account.';
            }
        }

        return $reasons;
    }

    /** @param list<int> $ids
     * @param  array<int, string>  $fingerprints
     */
    public function delete(string $type, array $ids, User $actor, string $password, array $fingerprints): int
    {
        $projectProofPaths = [];
        $deletedCount = DB::transaction(function () use ($type, $ids, $actor, $password, $fingerprints, &$projectProofPaths): int {
            $admin = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($admin->role === 'admin', 403);
            if (! Hash::check($password, $admin->password)) {
                throw ValidationException::withMessages(['password' => 'The admin password is incorrect. Nothing was deleted.']);
            }
            if ($type === 'finance') {
                Budget::withTrashed()->whereIn('id', FinanceTransaction::query()->whereKey($ids)->select('budget_id'))->orderBy('id')->lockForUpdate()->get();
            }
            if ($type === 'residents') {
                Household::query()->whereIn('id', Resident::query()->whereKey($ids)->select('household_id'))->orderBy('id')->lockForUpdate()->get(['id']);
            }
            $records = $this->records($type, $ids, true);
            if ($type === 'projects') {
                $projectProofPaths = $records->pluck('proof_image_path')->filter()->all();
            }
            foreach ($records as $record) {
                if (! isset($fingerprints[$record->id]) || ! hash_equals($fingerprints[$record->id], $this->fingerprint($record))) {
                    throw ValidationException::withMessages(['ids' => 'A selected record changed after you opened the warning. Nothing was deleted. Review the latest records and try again.']);
                }
                $blockers = $this->blockers($type, $record, $admin);
                if ($blockers !== []) {
                    throw ValidationException::withMessages(['ids' => $this->label($type, $record).': '.implode(' ', $blockers).' Nothing was deleted.']);
                }
            }
            foreach ($records as $record) {
                if ($type === 'activities') {
                    $record->deleted_by = $admin->id;
                    $record->save();
                }
                $record->delete();
                if ($type === 'users') {
                    DB::table('sessions')->where('user_id', $record->id)->delete();
                    DB::table('password_reset_tokens')->where('email', $record->email)->delete();
                }
                if (in_array($type, ['households', 'residents', 'emergency', 'health', 'finance'], true)) {
                    DataImportItem::query()->where('type', $type)->where('record_id', $record->id)->delete();
                }
            }
            RecordDeletion::create(['actor_id' => $admin->id, 'type' => $type, 'record_ids' => $ids, 'record_count' => count($ids)]);

            return count($ids);
        }, 3);

        if ($projectProofPaths !== []) {
            Storage::disk('local')->delete($projectProofPaths);
        }

        return $deletedCount;
    }
}
