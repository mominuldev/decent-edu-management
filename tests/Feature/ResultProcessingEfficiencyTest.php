<?php

namespace Tests\Feature;

use App\Models\Academic\AcademicYear;
use App\Models\Academic\ClassConfig;
use App\Models\Academic\SchoolClass;
use App\Models\Academic\Section;
use App\Models\Academic\Shift;
use App\Models\Academic\Subject;
use App\Models\Attendance\StudentAttendance;
use App\Models\Branch;
use App\Models\Examinations\Exam;
use App\Models\Examinations\Grade;
use App\Models\Examinations\Mark;
use App\Models\Examinations\MarkConfig;
use App\Models\Examinations\ShortCode;
use App\Models\Examinations\StudentExamResult;
use App\Models\Organization;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * W9 release gate: the two hottest write paths stay bounded.
 *
 * Result processing ran a marks query per student per subject, a grade-band query and a pass-mark
 * SUM per row, and an `updateOrCreate` per row — roughly 5,000 queries for a class of 200 across
 * 12 subjects, inside one long transaction, on the busiest day of the term. Attendance ran ~180
 * queries for a class of 60, with no transaction at all.
 *
 * Counting queries rather than timing keeps this stable on any machine, and it fails loudly if
 * someone reintroduces a per-row lookup.
 */
class ResultProcessingEfficiencyTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private ClassConfig $classConfig;

    private Exam $exam;

    private AcademicYear $year;

    /** @var list<int> */
    private array $studentIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);

        $class = SchoolClass::create(['branch_id' => $this->branch->id, 'name' => 'Six']);
        $shift = Shift::create(['branch_id' => $this->branch->id, 'name' => 'Morning']);
        $section = Section::create(['branch_id' => $this->branch->id, 'name' => 'A']);
        $this->classConfig = ClassConfig::create([
            'branch_id' => $this->branch->id, 'class_id' => $class->id,
            'shift_id' => $shift->id, 'section_id' => $section->id,
        ]);
        $this->year = AcademicYear::create(['branch_id' => $this->branch->id, 'name' => '2026', 'is_current' => true]);
        $this->exam = Exam::create(['branch_id' => $this->branch->id, 'name' => 'Half Yearly']);

        Grade::create([
            'branch_id' => $this->branch->id, 'class_id' => $class->id, 'name' => 'A',
            'mark_from' => 0, 'mark_to' => 100, 'grade_point' => 5, 'status' => true,
        ]);

        // 25 students × 6 subjects = 150 subject results in one run.
        $subjects = collect(range(1, 6))->map(fn (int $i) => Subject::create([
            'branch_id' => $this->branch->id, 'name' => "Subject {$i}",
        ]));

        $written = ShortCode::firstOrCreate(['branch_id' => $this->branch->id, 'name' => 'Written']);

        $configs = $subjects->map(fn (Subject $s) => MarkConfig::create([
            'branch_id' => $this->branch->id, 'class_config_id' => $this->classConfig->id,
            'exam_id' => $this->exam->id, 'subject_id' => $s->id, 'short_code_id' => $written->id,
            'total_marks' => 100, 'pass_mark' => 33, 'status' => true,
        ]));

        foreach (range(1, 25) as $i) {
            $student = Student::create([
                'branch_id' => $this->branch->id, 'student_uid' => "STU-{$i}", 'name' => "Student {$i}",
                'sex' => 'male', 'fathers_name' => 'F', 'mothers_name' => 'M', 'status' => 'active',
            ]);
            $this->studentIds[] = $student->id;

            Enrollment::create([
                'branch_id' => $this->branch->id, 'student_id' => $student->id,
                'academic_year_id' => $this->year->id, 'class_config_id' => $this->classConfig->id,
                'roll' => (string) $i, 'is_current' => true,
            ]);

            foreach ($configs as $config) {
                Mark::create([
                    'branch_id' => $this->branch->id, 'student_id' => $student->id,
                    'mark_config_id' => $config->id, 'exam_id' => $this->exam->id,
                    'obtained' => 40 + ($i % 50), 'is_absent' => false,
                ]);
            }
        }

        $this->actingAsSuperAdmin($this->branch);
    }

    /** @return array{0: mixed, 1: int} */
    private function countingQueries(callable $work): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $result = $work();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$result, $count];
    }

    public function test_general_process_stays_bounded_for_a_whole_class(): void
    {
        [$response, $queries] = $this->countingQueries(fn () => $this->postJson('/api/v1/examinations/results/general-process', [
            'class_config_id' => $this->classConfig->id,
            'exam_id' => $this->exam->id,
        ]));

        $response->assertStatus(200)->assertJsonPath('data.subject_results_processed', 150);
        $this->assertSame(150, StudentExamResult::count());

        // Bulk reads plus one chunked upsert. The old path issued well over a thousand here.
        $this->assertLessThan(
            30,
            $queries,
            "General process issued {$queries} queries for 25 students × 6 subjects — a per-row lookup is back.",
        );
    }

    public function test_merit_process_stays_bounded(): void
    {
        $this->postJson('/api/v1/examinations/results/general-process', [
            'class_config_id' => $this->classConfig->id,
            'exam_id' => $this->exam->id,
        ])->assertStatus(200);

        [$response, $queries] = $this->countingQueries(fn () => $this->postJson('/api/v1/examinations/results/merit-process', [
            'class_id' => $this->classConfig->class_id,
            'exam_id' => $this->exam->id,
        ]));

        $response->assertStatus(200)->assertJsonPath('data.students_processed', 25);

        // Ranking happens in memory before the write, so there is no second pass of UPDATEs.
        $this->assertLessThan(
            20,
            $queries,
            "Merit process issued {$queries} queries for 25 students — positions are being written one at a time.",
        );
    }

    public function test_taking_attendance_is_bounded_and_atomic(): void
    {
        $entries = collect($this->studentIds)->map(fn (int $id) => [
            'student_id' => $id,
            'status' => 'present',
        ])->all();

        [$response, $queries] = $this->countingQueries(fn () => $this->postJson('/api/v1/attendance/students/take', [
            'class_config_id' => $this->classConfig->id,
            'date' => now()->toDateString(),
            'entries' => $entries,
        ]));

        $response->assertStatus(200);
        $this->assertSame(25, StudentAttendance::count());

        $this->assertLessThan(
            15,
            $queries,
            "Taking attendance issued {$queries} queries for 25 students — the per-student loop is back.",
        );
    }

    public function test_taking_attendance_rejects_an_oversized_register(): void
    {
        $entries = collect(range(1, 301))->map(fn () => [
            'student_id' => $this->studentIds[0],
            'status' => 'present',
        ])->all();

        $this->postJson('/api/v1/attendance/students/take', [
            'class_config_id' => $this->classConfig->id,
            'date' => now()->toDateString(),
            'entries' => $entries,
        ])->assertStatus(422);
    }
}
