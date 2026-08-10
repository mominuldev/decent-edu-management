<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Hands out the next number in a per-branch sequence, exactly once.
 *
 * The counter row is claimed with SELECT ... FOR UPDATE, so two callers racing for a receipt
 * number in the same branch queue rather than both reading the same value. Call it inside the
 * transaction that writes the numbered row: the nested transaction below becomes a savepoint, and
 * the lock is then held until the outer commit, which is what makes the number safe to use.
 *
 * Numbers are consumed rather than recomputed. A rolled-back transaction leaves a gap — the right
 * trade, because a gap in a receipt book is auditable and a duplicate receipt number is not.
 */
class BranchSequence
{
    /**
     * @param  string  $key  Sequence name within the branch, e.g. `receipt`, `voucher:receive`.
     * @param  Closure(): int|null  $seed  Highest number already issued, used only the first time
     *                                     this branch asks for this key. Lets an existing
     *                                     installation carry on from where it left off instead of
     *                                     restarting at 1 and colliding with every row it has.
     */
    public static function next(int $branchId, string $key, ?Closure $seed = null): int
    {
        return DB::transaction(function () use ($branchId, $key, $seed) {
            $row = self::lock($branchId, $key);

            if ($row === null) {
                $start = $seed ? (int) $seed() : 0;

                try {
                    DB::table('branch_sequences')->insert([
                        'branch_id' => $branchId,
                        'sequence_key' => $key,
                        'next_value' => $start + 2,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    return $start + 1;
                } catch (QueryException) {
                    // Another request created the row between our read and this insert. Its value
                    // is authoritative; take the normal path against it.
                    $row = self::lock($branchId, $key);

                    if ($row === null) {
                        throw new \RuntimeException("Could not claim sequence [{$key}] for branch {$branchId}.");
                    }
                }
            }

            DB::table('branch_sequences')
                ->where('id', $row->id)
                ->update(['next_value' => $row->next_value + 1, 'updated_at' => now()]);

            return (int) $row->next_value;
        });
    }

    private static function lock(int $branchId, string $key): ?object
    {
        return DB::table('branch_sequences')
            ->where('branch_id', $branchId)
            ->where('sequence_key', $key)
            ->lockForUpdate()
            ->first();
    }

    /**
     * The highest number already used in a column like `RCPT-000042`, or 0 for a fresh branch.
     *
     * Reads the column rather than counting rows, so deleted or manually-entered rows cannot make
     * the sequence restart underneath an existing number. Runs once per branch per key — the first
     * time the sequence is asked for — so the full scan is affordable and the parsing is done in
     * PHP to stay portable across MySQL and the sqlite used by the test suite.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     */
    public static function highestExisting($query, string $column): int
    {
        return (int) $query->pluck($column)
            ->map(fn (?string $value) => (int) preg_replace('/\D/', '', (string) $value))
            ->max();
    }
}
