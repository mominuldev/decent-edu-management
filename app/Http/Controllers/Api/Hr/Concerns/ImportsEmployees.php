<?php

namespace App\Http\Controllers\Api\Hr\Concerns;

use App\Jobs\ProcessImportBatch;
use App\Models\Imports\ImportBatch;
use App\Support\ApiResponse;
use App\Support\Hr\EmployeeImporter;
use App\Support\Hr\RawSheetImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV/XLSX bulk import for an employee resource. Companion to ManagesEmployeeRecords, which
 * supplies employeeType() and branchId().
 */
trait ImportsEmployees
{
    /** Blank template with the expected headers and one example row. */
    public function importSample(): StreamedResponse
    {
        $csv = EmployeeImporter::sampleCsv($this->employeeType());
        $filename = $this->employeeType().'-import-sample.csv';

        return response()->streamDownload(fn () => print ($csv), $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Import a spreadsheet. Reported per row rather than all-or-nothing: valid rows land,
     * invalid ones come back with their line number and reason so they can be fixed and resent.
     *
     * Parsing and header validation stay here, so a malformed file is still rejected immediately
     * with a useful message. Only the slow part — creating the employees — moves to the queue.
     */
    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:5120'],
        ], [
            'file.max' => 'The file may not be larger than 5 MB.',
            'file.mimes' => 'Upload a .csv or .xlsx file.',
        ]);

        $sheets = Excel::toArray(new RawSheetImport, $request->file('file'));
        $rows = $sheets[0] ?? [];

        abort_if(count($rows) < 2, 422, 'The file has no data rows below the header.');

        $header = array_map(
            fn ($h) => str_replace(' ', '_', mb_strtolower(trim((string) $h))),
            array_shift($rows),
        );

        $missing = array_diff(['employee_uid', 'name', 'designation', 'sex', 'joining_date'], $header);
        abort_if(
            $missing !== [],
            422,
            'The file is missing required columns: '.implode(', ', $missing).'. Download the sample to see the expected headers.',
        );

        abort_if(
            count($rows) > ImportBatch::MAX_ROWS,
            422,
            'The file has '.count($rows).' rows; the limit is '.ImportBatch::MAX_ROWS.' per upload.',
        );

        $keyed = array_map(
            fn (array $row) => array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), null)),
            $rows,
        );

        $batch = ImportBatch::create([
            'branch_id' => $this->branchId(),
            'type' => $this->employeeType() === 'teacher' ? 'teachers' : 'staff',
            'status' => 'queued',
            'total_rows' => count($keyed),
            'rows' => $keyed,
            'requested_by' => auth()->id(),
        ]);

        ProcessImportBatch::dispatch($batch->id);

        return ApiResponse::success($batch->fresh()->toPayload(), 'Import queued.', status: 202);
    }
}
