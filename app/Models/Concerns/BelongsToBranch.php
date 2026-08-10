<?php

namespace App\Models\Concerns;

use App\Models\Branch;
use App\Support\BranchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Row-level multi-branch isolation. Any model using this trait is automatically
 * filtered to the active branch on every query, and stamped with that branch_id
 * on create. Bypass deliberately (e.g. cross-branch reports) with
 * Model::query()->withoutGlobalScope('branch') or the withoutBranchScope() scope.
 *
 * The scope fails *closed*: with no active branch it matches nothing rather than
 * everything. It used to skip the where clause entirely when BranchContext was
 * unset, which made isolation depend on every controller remembering to call
 * BranchContext::idOrFail() — the next read-only endpoint written without it
 * would have quietly served every branch's rows. Code that legitimately runs
 * without a branch (console commands, cross-branch reports, a webhook resolving
 * its own tenant) says so with withoutBranchScope(), which is the point: the
 * bypass is visible in the query rather than implied by the absence of a
 * request.
 */
trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope('branch', function (Builder $builder): void {
            $branchId = app(BranchContext::class)->id();
            $table = $builder->getModel()->getTable();

            $branchId === null
                ? $builder->whereRaw('1 = 0')
                : $builder->where($table.'.branch_id', $branchId);
        });

        static::creating(function (Model $model): void {
            if (empty($model->branch_id)) {
                $model->branch_id = app(BranchContext::class)->id();
            }
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeWithoutBranchScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope('branch');
    }
}
