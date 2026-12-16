<?php

namespace App;

use App\Models\EvacuationCenter;
use App\Models\EvacuationStay;
use App\Models\Resident;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EvacuationAttendance
{
    public function code(EvacuationCenter $center, string $action): string
    {
        $prefix = $center->reference.'-'.strtoupper($action);

        return $prefix.'-'.strtoupper(substr(hash_hmac('sha256', $prefix, $center->attendance_key), 0, 20));
    }

    /** @return array{center: EvacuationCenter, action: string, code: string}|null */
    public function resolve(string $code): ?array
    {
        $code = strtoupper(trim($code));
        if (! preg_match('/^(EV-[0-9]{4,19})-(IN|OUT)-[A-F0-9]{20}$/D', $code, $matches)) {
            return null;
        }

        $id = RegistryId::parse($matches[1], 'EV');
        $center = $id ? EvacuationCenter::find($id) : null;
        $action = strtolower($matches[2]);
        if (! $center || ! hash_equals($this->code($center, $action), $code)) {
            return null;
        }

        return compact('center', 'action', 'code');
    }

    public function record(int $centerId, int $residentId, string $action, int $actorId, ?string $code = null): string
    {
        return DB::transaction(function () use ($centerId, $residentId, $action, $actorId, $code): string {
            $center = EvacuationCenter::query()->lockForUpdate()->findOrFail($centerId);
            if ($code !== null && ! hash_equals($this->code($center, $action), $code)) {
                throw ValidationException::withMessages(['code' => 'This attendance code has been replaced. Scan the current code at the center.']);
            }
            if (! Resident::query()->lockForUpdate()->find($residentId)) {
                throw ValidationException::withMessages(['resident_reference' => 'The resident record is unavailable.']);
            }

            $stay = EvacuationStay::query()->where('active_resident_id', $residentId)->lockForUpdate()->first();

            if ($action === 'out') {
                if (! $stay || $stay->evacuation_center_id !== $center->id) {
                    throw ValidationException::withMessages(['attendance' => 'This resident has no active stay at this center. Check the sign-out code or ask staff.']);
                }
                $stay->update(['active_resident_id' => null, 'checked_out_at' => now(), 'checked_out_by' => $actorId]);

                return 'Sign-out recorded at '.$center->name.'.';
            }

            if ($stay) {
                if ($stay->evacuation_center_id === $center->id) {
                    return 'This resident is already checked in at '.$center->name.'.';
                }
                throw ValidationException::withMessages(['attendance' => 'Sign out of the previous center before checking in here.']);
            }
            if (! $center->is_open) {
                throw ValidationException::withMessages(['attendance' => 'This center is currently closed to new arrivals.']);
            }

            $center->stays()->create([
                'resident_id' => $residentId,
                'active_resident_id' => $residentId,
                'checked_in_at' => now(),
                'checked_in_by' => $actorId,
            ]);

            return 'Check-in recorded at '.$center->name.'.';
        }, 3);
    }

    /** @return array<string, int> */
    public function overviewTotals(): array
    {
        return [
            'Open centers' => EvacuationCenter::where('is_open', true)->count(),
            'Current evacuees' => EvacuationStay::whereNull('checked_out_at')->count(),
        ];
    }

    /** @return list<array{date: string, arrivals: int, departures: int}> */
    public function dailyTotals(?EvacuationCenter $center = null): array
    {
        $today = CarbonImmutable::instance(now('Asia/Manila'))->startOfDay();
        $start = $today->subDays(6);
        $until = $today->addDay()->utc();
        $stats = [];
        $columns = ['checked_in_at' => 'arrivals', 'checked_out_at' => 'departures'];

        foreach ($columns as $column => $direction) {
            $query = EvacuationStay::query()->when($center, fn ($stays) => $stays->whereBelongsTo($center))
                ->where($column, '>=', $start->utc())->where($column, '<', $until);

            for ($day = 0; $day < 7; $day++) {
                $from = $start->addDays($day);
                $query->selectRaw("COUNT(CASE WHEN $column >= ? AND $column < ? THEN 1 END) AS day_$day", [
                    $from->utc(), $from->addDay()->utc(),
                ]);
                $stats[$day]['date'] = $from->format('M j');
            }

            $counts = $query->first();
            for ($day = 0; $day < 7; $day++) {
                $stats[$day][$direction] = (int) $counts->{"day_$day"};
            }
        }

        return $stats;
    }
}
