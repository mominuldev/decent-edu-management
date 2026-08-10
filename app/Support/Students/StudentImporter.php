<?php

namespace App\Support\Students;

use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use Illuminate\Support\Facades\DB;

/**
 * Bulk-creates students and their enrolments. Rows are independent: a bad row is reported with its
 * index and reason and the rest still land, so one duplicate roll in a 1,200-row file does not cost
 * the whole upload.
 *
 * Extracted from StudentController::bulkRegister when imports moved onto the queue, so the request
 * and the job run exactly the same code.
 */
class StudentImporter
{
    public function __construct(
        private readonly int $branchId,
        private readonly int $academicYearId,
        private readonly int $classConfigId,
        private readonly ?int $userId = null,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  callable(int, int): void|null  $onProgress  called with (processed, total)
     * @return array{created: list<array<string, mixed>>, failed: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function import(array $rows, ?callable $onProgress = null): array
    {
        $created = [];
        $failed = [];

        foreach ($rows as $index => $row) {
            try {
                // The student and the enrolment are one unit of work. Without this, a row whose
                // enrolment collided on (roll, class_config, year) left an orphaned student behind
                // — a real gap the old per-row loop had, and one its own test documented.
                $student = DB::transaction(function () use ($row) {
                    $student = Student::create([
                        'branch_id' => $this->branchId,
                        'student_uid' => $row['student_uid'],
                        'name' => $row['name'],
                        'sex' => $row['sex'],
                        'fathers_name' => $row['fathers_name'],
                        'mothers_name' => $row['mothers_name'],
                        'birth_certificate_no' => $row['birth_certificate_no'] ?? null,
                        'father_nid' => $row['father_nid'] ?? null,
                        'mother_nid' => $row['mother_nid'] ?? null,
                        'mobile' => $row['mobile'] ?? null,
                        'status' => 'active',
                        'created_by' => $this->userId,
                    ]);

                    Enrollment::create([
                        'branch_id' => $this->branchId,
                        'student_id' => $student->id,
                        'academic_year_id' => $this->academicYearId,
                        'class_config_id' => $this->classConfigId,
                        'roll' => $row['roll'],
                        'is_current' => true,
                        'enrolled_at' => now(),
                        'created_by' => $this->userId,
                    ]);

                    return $student;
                });

                $created[] = ['index' => $index, 'student_uid' => $student->student_uid, 'id' => $student->id];
            } catch (\Throwable $e) {
                $failed[] = [
                    'index' => $index,
                    'line' => $index + 1,
                    'student_uid' => $row['student_uid'] ?? null,
                    'errors' => [$e->getMessage()],
                ];
            }

            if ($onProgress) {
                $onProgress($index + 1, count($rows));
            }
        }

        return [
            'created' => $created,
            'failed' => $failed,
            'summary' => [
                'total' => count($rows),
                'created_count' => count($created),
                'failed_count' => count($failed),
            ],
        ];
    }
}
