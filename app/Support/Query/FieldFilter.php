<?php

namespace App\Support\Query;

use Illuminate\Support\Collection;

/**
 * `?fields=id,name,roll` trimming for the biggest list endpoints.
 *
 * A student list carries around thirty fields; a picker needs three. Trimming
 * happens after the query rather than in the SELECT, so it can never change
 * which rows come back or break an accessor that depends on another column —
 * it is a payload concern, not a query one.
 *
 * An unknown field name is ignored rather than rejected: a newer client asking
 * for a field an older server doesn't have should degrade, not fail.
 */
class FieldFilter
{
    /** Always kept, whatever is asked for — a row nobody can identify is useless. */
    private const ALWAYS = ['id'];

    /** @return list<string>|null Null when no trimming was requested. */
    public static function parse(?string $fields): ?array
    {
        if (blank($fields)) {
            return null;
        }

        $requested = collect(explode(',', $fields))
            ->map(fn (string $f) => trim($f))
            ->filter()
            ->merge(self::ALWAYS)
            ->unique()
            ->values();

        return $requested->isEmpty() ? null : $requested->all();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public static function apply(Collection $rows, ?string $fields): Collection
    {
        $keep = self::parse($fields);

        if ($keep === null) {
            return $rows;
        }

        return $rows->map(fn (array $row) => array_intersect_key($row, array_flip($keep)));
    }
}
