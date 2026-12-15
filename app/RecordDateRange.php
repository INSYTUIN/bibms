<?php

namespace App;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class RecordDateRange
{
    public static function rules(Request $request): array
    {
        $date = ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:9999-12-31'];

        return [
            'from' => $date,
            'to' => [...$date, Rule::when($request->filled('from'), 'after_or_equal:from')],
        ];
    }

    /** @param array{from?: string|null, to?: string|null} $filters */
    public static function apply(Builder $query, string $column, array $filters, bool $utcTimestamp = false): Builder
    {
        if (isset($filters['from'])) {
            $from = $utcTimestamp ? CarbonImmutable::parse($filters['from'], 'Asia/Manila')->startOfDay()->utc() : $filters['from'];
            $query->where($column, '>=', $from);
        }
        if (isset($filters['to'])) {
            if ($utcTimestamp) {
                $nextDay = CarbonImmutable::parse($filters['to'], 'Asia/Manila')->addDay()->startOfDay()->utc();
                $query->where($column, '<', $nextDay);
            } else {
                $query->where($column, '<=', $filters['to'].' 23:59:59.999999');
            }
        }

        return $query;
    }
}
