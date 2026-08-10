<?php

namespace App\Rules;

use App\Support\BranchContext;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * "This id exists, in *this* branch."
 *
 * The idiom it replaces appears dozens of times across the controllers:
 *
 *     Rule::exists('class_configs', 'id')->where('branch_id', $branchId)
 *
 * — which needs `$branchId` in scope at every call site, and so pushed
 * `BranchContext::idOrFail()` into the top of nearly every controller method purely to build a
 * validation rule. This asks the context itself.
 *
 * It fails closed: with no active branch it matches nothing, the same posture as the
 * `BelongsToBranch` global scope. A validation rule that passed while unscoped would be a way in.
 */
class ExistsInBranch implements ValidationRule
{
    public function __construct(
        private readonly string $table,
        private readonly string $column = 'id',
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $branchId = app(BranchContext::class)->id();

        if ($branchId === null) {
            $fail('The selected :attribute is invalid.');

            return;
        }

        $exists = DB::table($this->table)
            ->where($this->column, $value)
            ->where('branch_id', $branchId)
            ->when(
                // Soft-deleted rows are gone as far as a picker is concerned. Checked rather than
                // assumed, since not every branch-scoped table has the column.
                $this->hasSoftDeletes(),
                fn ($q) => $q->whereNull('deleted_at'),
            )
            ->exists();

        if (! $exists) {
            $fail('The selected :attribute is invalid.');
        }
    }

    private function hasSoftDeletes(): bool
    {
        return DB::getSchemaBuilder()->hasColumn($this->table, 'deleted_at');
    }
}
