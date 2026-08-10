<?php

namespace App\Jobs;

use App\Models\Imports\ImportBatch;
use App\Support\BranchContext;
use App\Support\Hr\EmployeeImporter;
use App\Support\Students\StudentImporter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Runs a bulk import off the request thread.
 *
 * Progress is written back to the batch as it goes, so the upload screen can show a real bar
 * rather than a spinner of unknown length. Row-level failures are collected, never fatal: the
 * batch completes with a per-row error report the operator can download, fix and resend.
 *
 * The batch carries its own branch — nothing here is scoped by a request, and the global scope
 * fails closed without it.
 */
class ProcessImportBatch implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** A 5,000-row import is minutes of work, not seconds. */
    public int $timeout = 900;

    public function __construct(private readonly int $batchId) {}

    public function handle(): void
    {
        $batch = ImportBatch::withoutBranchScope()->findOrFail($this->batchId);

        app(BranchContext::class)->set($batch->branch_id);

        $batch->update(['status' => 'processing']);

        try {
            $result = $this->run($batch);

            $batch->update([
                'status' => 'completed',
                'processed_rows' => $batch->total_rows,
                'created_count' => $result['summary']['created_count'],
                'failed_count' => $result['summary']['failed_count'],
                'errors' => $result['failed'],
                // The rows have been consumed; keeping thousands of them forever is dead weight
                // and, for student records, personal data with no reason to persist.
                'rows' => null,
                'completed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $batch->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'completed_at' => now(),
            ]);

            throw $e;
        }
    }

    /**
     * @return array{created: list<array<string, mixed>>, failed: list<array<string, mixed>>, summary: array<string, int>}
     */
    private function run(ImportBatch $batch): array
    {
        $rows = $batch->rows ?? [];
        $context = $batch->context ?? [];

        // Written every 25 rows rather than every row: the point is a moving bar, and an UPDATE
        // per row would reintroduce exactly the per-row write this workstream removed.
        $onProgress = function (int $processed) use ($batch) {
            if ($processed % 25 === 0) {
                $batch->update(['processed_rows' => $processed]);
            }
        };

        if ($batch->type === 'students') {
            return (new StudentImporter(
                $batch->branch_id,
                (int) $context['academic_year_id'],
                (int) $context['class_config_id'],
                $batch->requested_by,
            ))->import($rows, $onProgress);
        }

        return (new EmployeeImporter($batch->branch_id, $batch->type === 'teachers' ? 'teacher' : 'staff'))
            ->import($rows, $onProgress);
    }
}
