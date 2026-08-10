<?php

namespace App\Support\Hr;

use App\Models\Hr\Designation;
use App\Models\Hr\Employee;
use App\Models\Hr\HrSection;
use Illuminate\Support\Facades\Validator;

/**
 * Bulk-creates employees from an uploaded spreadsheet. Rows are independent: a bad row is
 * reported with its line number and the rest still import, so one typo in a 300-row file
 * doesn't cost the whole upload.
 *
 * Designation and department are matched by name rather than id — the person preparing the
 * file has names in front of them, not database keys.
 */
class EmployeeImporter
{
    /** Header names accepted in the uploaded file, in the order the sample writes them. */
    public const COLUMNS = [
        'employee_uid', 'name', 'name_bn', 'designation', 'department', 'sex',
        'mobile', 'email', 'nid', 'dob', 'joining_date', 'employment_type',
        'monthly_salary', 'education', 'present_address',
    ];

    public const MAX_ROWS = 500;

    public function __construct(
        private readonly int $branchId,
        private readonly string $employeeType,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $rows  Header-keyed rows, in file order.
     * @param  callable(int, int): void|null  $onProgress  called with (processed, total); lets a
     *                                                     queued batch report a moving progress bar
     * @return array{created: list<array<string, mixed>>, failed: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function import(array $rows, ?callable $onProgress = null): array
    {
        $designations = Designation::pluck('id', 'name')
            ->mapWithKeys(fn ($id, $name) => [mb_strtolower(trim((string) $name)) => $id]);
        $sections = HrSection::pluck('id', 'name')
            ->mapWithKeys(fn ($id, $name) => [mb_strtolower(trim((string) $name)) => $id]);

        $created = [];
        $failed = [];
        $seenUids = [];

        foreach ($rows as $index => $row) {
            // Reported at the top so blank and rejected rows still advance the bar — several paths
            // below `continue`, and a progress call at the end of the body would miss them.
            if ($onProgress) {
                $onProgress($index, count($rows));
            }

            // +2: one for the header line, one because spreadsheets are 1-indexed.
            $line = $index + 2;
            $row = $this->normalise($row);

            if ($this->isBlank($row)) {
                continue;
            }

            $designationId = $designations->get(mb_strtolower((string) ($row['designation'] ?? '')));
            $sectionId = $sections->get(mb_strtolower((string) ($row['department'] ?? '')));

            $validator = Validator::make($row, [
                'employee_uid' => "required|string|max:100|unique:employees,employee_uid,NULL,id,branch_id,{$this->branchId}",
                'name' => 'required|string|max:255',
                'name_bn' => 'nullable|string|max:255',
                'sex' => 'required|in:male,female,other',
                'mobile' => 'nullable|string|max:20',
                'email' => 'nullable|email|max:255',
                'nid' => 'nullable|string|max:50',
                'dob' => 'nullable|date',
                'joining_date' => 'required|date',
                'employment_type' => 'nullable|in:permanent,contract,temporary',
                'monthly_salary' => 'nullable|numeric|min:0',
                'education' => 'nullable|string|max:255',
                'present_address' => 'nullable|string|max:1000',
            ]);

            if ($row['designation'] === null || $row['designation'] === '') {
                $validator->after(fn ($v) => $v->errors()->add('designation', 'Designation is required.'));
            } elseif ($designationId === null) {
                $validator->after(fn ($v) => $v->errors()->add('designation', "No designation named \"{$row['designation']}\" exists in this branch."));
            }

            if (! empty($row['department']) && $sectionId === null) {
                $validator->after(fn ($v) => $v->errors()->add('department', "No department named \"{$row['department']}\" exists in this branch."));
            }

            // Uniqueness inside the file itself — the DB rule above can't see rows we
            // haven't inserted yet, so a file listing the same uid twice would pass it.
            $uidKey = mb_strtolower((string) $row['employee_uid']);
            if ($uidKey !== '' && isset($seenUids[$uidKey])) {
                $validator->after(fn ($v) => $v->errors()->add('employee_uid', "Duplicated in this file (also on line {$seenUids[$uidKey]})."));
            }

            if ($validator->fails()) {
                $failed[] = [
                    'line' => $line,
                    'employee_uid' => $row['employee_uid'],
                    'name' => $row['name'],
                    'errors' => $validator->errors()->all(),
                ];

                continue;
            }

            $seenUids[$uidKey] = $line;

            $employee = Employee::create([
                'branch_id' => $this->branchId,
                'employee_type' => $this->employeeType,
                'employee_uid' => $row['employee_uid'],
                'name' => $row['name'],
                'name_bn' => $row['name_bn'],
                'designation_id' => $designationId,
                'hr_section_id' => $sectionId,
                'sex' => $row['sex'],
                'mobile' => $row['mobile'],
                'email' => $row['email'],
                'nid' => $row['nid'],
                'dob' => $row['dob'],
                'joining_date' => $row['joining_date'],
                'employment_type' => $row['employment_type'] ?: 'permanent',
                'monthly_salary' => $row['monthly_salary'],
                'education' => $row['education'],
                'present_address' => $row['present_address'],
                'status' => 'active',
                'created_by' => auth()->id(),
            ]);

            $created[] = ['line' => $line, 'id' => $employee->id, 'employee_uid' => $employee->employee_uid];
        }

        if ($onProgress) {
            $onProgress(count($rows), count($rows));
        }

        return [
            'created' => $created,
            'failed' => $failed,
            'summary' => [
                'total' => count($created) + count($failed),
                'created_count' => count($created),
                'failed_count' => count($failed),
            ],
        ];
    }

    /** Trim every cell, map blanks to null, and guarantee every expected key exists. */
    private function normalise(array $row): array
    {
        $out = [];
        foreach (self::COLUMNS as $column) {
            $value = $row[$column] ?? null;
            $value = is_string($value) ? trim($value) : $value;
            $out[$column] = ($value === '' ? null : $value);
        }

        $out['sex'] = $out['sex'] ? mb_strtolower((string) $out['sex']) : null;
        $out['employment_type'] = $out['employment_type'] ? mb_strtolower((string) $out['employment_type']) : null;

        return $out;
    }

    private function isBlank(array $row): bool
    {
        return collect($row)->every(fn ($v) => $v === null);
    }

    /** The downloadable template: headers plus one worked example. */
    public static function sampleCsv(string $employeeType): string
    {
        $example = [
            'employee_uid' => $employeeType === 'teacher' ? 'T-001' : 'S-001',
            'name' => $employeeType === 'teacher' ? 'Abdul Karim' : 'Nasir Ahmed',
            'name_bn' => $employeeType === 'teacher' ? 'আব্দুল করিম' : 'নাসির আহমেদ',
            'designation' => $employeeType === 'teacher' ? 'Assistant Teacher' : 'Office Assistant',
            'department' => 'Science',
            'sex' => 'male',
            'mobile' => '01711000000',
            'email' => 'example@school.edu.bd',
            'nid' => '1234567890',
            'dob' => '1990-01-15',
            'joining_date' => '2020-01-01',
            'employment_type' => 'permanent',
            'monthly_salary' => '25000',
            'education' => $employeeType === 'teacher' ? 'M.Sc in Physics' : 'B.A.',
            'present_address' => 'Rajshahi',
        ];

        $out = fopen('php://temp', 'r+');
        fputcsv($out, self::COLUMNS);
        fputcsv($out, array_map(fn (string $c) => $example[$c] ?? '', self::COLUMNS));
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv;
    }
}
