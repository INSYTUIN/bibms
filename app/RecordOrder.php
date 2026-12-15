<?php

namespace App;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

final class RecordOrder
{
    /** @param non-empty-array<string, array{string, non-empty-array<string, 'asc'|'desc'>}> $choices */
    public function __construct(private readonly array $choices) {}

    public function rule(): In
    {
        return Rule::in(array_keys($this->choices));
    }

    /** @return array<string, string> */
    public function labels(): array
    {
        return array_map(fn (array $choice): string => $choice[0], $this->choices);
    }

    public function apply(Builder $query, ?string $choice): Builder
    {
        $sort = $this->choices[$choice] ?? $this->choices[array_key_first($this->choices)];
        foreach ($sort[1] as $column => $direction) {
            $query->orderBy($column, $direction);
        }

        return $query;
    }
}
