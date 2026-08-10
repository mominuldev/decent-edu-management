<?php

namespace App\Http\Controllers\Api\Imports;

use App\Http\Controllers\Controller;
use App\Models\Imports\ImportBatch;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Progress and error reporting for a queued bulk import.
 *
 * Mirrors the report-artifact flow: dispatch, poll here, download the outcome. Branch-scoped by the
 * global scope, so one branch cannot read another's import.
 */
class ImportBatchController extends Controller
{
    public function show(int $id): JsonResponse
    {
        $batch = ImportBatch::findOrFail($id);

        return ApiResponse::success($batch->toPayload(), 'Import status retrieved.');
    }

    /**
     * The rejected rows as a CSV, so an operator can fix them and resend just those.
     *
     * Streamed rather than built in memory: a 5,000-row import that mostly failed would otherwise
     * assemble a large string to hand straight to the browser.
     */
    public function errors(int $id): StreamedResponse
    {
        $batch = ImportBatch::findOrFail($id);
        $rows = $batch->errors ?? [];

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['line', 'identifier', 'errors']);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['line'] ?? $row['index'] ?? '',
                    $row['employee_uid'] ?? $row['student_uid'] ?? '',
                    implode('; ', (array) ($row['errors'] ?? [])),
                ]);
            }

            fclose($out);
        }, "import-{$batch->id}-errors.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
