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
use App\Models\Examinations\Mark;
use App\Models\Examinations\MarkConfig;
use App\Models\Examinations\ShortCode;
use App\Models\Examinations\StudentExamResult;
use App\Models\Fees\StudentFee;
use App\Models\Organization;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Phase-4 examinations upgrade: one-step exam setup, the attendance-derived component,
 * exam-fee billing, bulk component edits, and weighted contribution.
 */
class ExamWizardTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private AcademicYear $year;

    private ClassConfig $classA;

    private ClassConfig $classB;

    private Subject $bangla;

    private Subject $english;

    private ShortCode $written;

    private ShortCode $mcq;

    protected function setUp(): void
    {
        parent::setUp();
        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);

        $b = $this->branch->id;
        $this->year = AcademicYear::create(['branch_id' => $b, 'name' => '2026', 'is_current' => true]);
        $class = SchoolClass::create(['branch_id' => $b, 'name' => 'Six']);
        $shift = Shift::create(['branch_id' => $b, 'name' => 'Morning']);
        $secA = Section::create(['branch_id' => $b, 'name' => 'A']);
        $secB = Section::create(['branch_id' => $b, 'name' => 'B']);

        $this->classA = ClassConfig::create(['branch_id' => $b, 'class_id' => $class->id, 'shift_id' => $shift->id, 'section_id' => $secA->id]);
        $this->classB = ClassConfig::create(['branch_id' => $b, 'class_id' => $class->id, 'shift_id' => $shift->id, 'section_id' => $secB->id]);

        $this->bangla = Subject::create(['branch_id' => $b, 'name' => 'Bangla', 'serial' => 1]);
        $this->english = Subject::create(['branch_id' => $b, 'name' => 'English', 'serial' => 2]);

        $this->written = ShortCode::create(['branch_id' => $b, 'name' => 'Written', 'serial' => 1]);
        $this->mcq = ShortCode::create(['branch_id' => $b, 'name' => 'MCQ', 'serial' => 2]);

        $this->actingAsSuperAdmin($this->branch);
    }

    private function enrol(ClassConfig $cc, string $roll): Student
    {
        $student = Student::create([
            'branch_id' => $this->branch->id,
            'student_uid' => 'S-'.$cc->id.'-'.$roll,
            'name' => 'Student '.$roll,
            'sex' => 'male',
            'fathers_name' => 'Father',
            'mothers_name' => 'Mother',
            'status' => 'active',
        ]);

        Enrollment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $student->id,
            'academic_year_id' => $this->year->id,
            'class_config_id' => $cc->id,
            'roll' => $roll,
            'is_current' => true,
        ]);

        return $student;
    }

    private function wizardPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Half Yearly 2026',
            'type' => 'monthly',
            'class_config_ids' => [$this->classA->id, $this->classB->id],
            'subject_ids' => [$this->bangla->id, $this->english->id],
            'short_code_id' => $this->written->id,
            'total_marks' => 100,
            'pass_mark' => 33,
        ], $overrides);
    }

    // ---- Wizard -----------------------------------------------------------------------

    public function test_preview_reports_what_would_be_created_without_writing(): void
    {
        $this->enrol($this->classA, '1');

        $this->postJson('/api/v1/examinations/exams/wizard/preview', $this->wizardPayload())
            ->assertOk()
            ->assertJsonPath('data.component_count', 4)   // 2 classes x 2 subjects
            ->assertJsonPath('data.student_count', 1);

        $this->assertSame(0, Exam::count());
        $this->assertSame(0, MarkConfig::count());
    }

    public function test_wizard_creates_the_exam_and_a_component_per_class_and_subject(): void
    {
        $this->postJson('/api/v1/examinations/exams/wizard', $this->wizardPayload())
            ->assertStatus(201)
            ->assertJsonPath('data.components_created', 4);

        $this->assertSame(1, Exam::count());
        $this->assertSame(4, MarkConfig::count());
        $this->assertSame(2, MarkConfig::where('class_config_id', $this->classA->id)->count());
    }

    public function test_wizard_rejects_a_duplicate_exam_name(): void
    {
        $this->postJson('/api/v1/examinations/exams/wizard', $this->wizardPayload())->assertStatus(201);

        $this->postJson('/api/v1/examinations/exams/wizard', $this->wizardPayload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('name');
    }

    public function test_wizard_rejects_a_pass_mark_above_the_total(): void
    {
        $this->postJson('/api/v1/examinations/exams/wizard', $this->wizardPayload(['pass_mark' => 120]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('pass_mark');
    }

    // ---- Exam fee ---------------------------------------------------------------------

    public function test_wizard_bills_every_enrolled_student_in_scope(): void
    {
        $this->enrol($this->classA, '1');
        $this->enrol($this->classA, '2');
        $this->enrol($this->classB, '1');

        $this->postJson('/api/v1/examinations/exams/wizard', $this->wizardPayload([
            'fee' => ['amount' => 250, 'due_date' => '2026-09-01', 'academic_year_id' => $this->year->id],
        ]))->assertStatus(201)->assertJsonPath('data.fees_created', 3);

        $this->assertSame(3, StudentFee::count());
        $this->assertEqualsWithDelta(250, (float) StudentFee::first()->payable_amount, 0.01);
    }

    public function test_a_second_exam_with_no_fee_bills_nobody(): void
    {
        $this->enrol($this->classA, '1');

        $this->postJson('/api/v1/examinations/exams/wizard', $this->wizardPayload())->assertStatus(201);

        $this->assertSame(0, StudentFee::count());
    }

    // ---- Attendance component ----------------------------------------------------------

    private function attendancePayload(): array
    {
        return $this->wizardPayload([
            'attendance' => [
                'short_code_id' => $this->mcq->id,
                'subject_id' => $this->bangla->id,
                'total_marks' => 10,
                'from' => '2026-08-01',
                'to' => '2026-08-31',
            ],
        ]);
    }

    public function test_wizard_adds_one_attendance_component_per_class(): void
    {
        $this->postJson('/api/v1/examinations/exams/wizard', $this->attendancePayload())
            ->assertStatus(201)
            ->assertJsonPath('data.components_created', 6); // 4 subject + 2 attendance

        $this->assertSame(2, MarkConfig::where('source', 'attendance')->count());
    }

    private function markAttendance(Student $s, ClassConfig $cc, array $statusesByDay): void
    {
        foreach ($statusesByDay as $day => $status) {
            StudentAttendance::create([
                'branch_id' => $this->branch->id,
                'student_id' => $s->id,
                'class_config_id' => $cc->id,
                'date' => sprintf('2026-08-%02d', $day),
                'status' => $status,
            ]);
        }
    }

    public function test_attendance_marks_are_computed_as_a_share_of_days_present(): void
    {
        $student = $this->enrol($this->classA, '1');
        // 8 of 10 recorded days present (late counts as present) -> 80% of 10 marks = 8.
        $this->markAttendance($student, $this->classA, [
            1 => 'present', 2 => 'present', 3 => 'present', 4 => 'present', 5 => 'late',
            6 => 'present', 7 => 'present', 8 => 'present', 9 => 'absent', 10 => 'absent',
        ]);

        $this->postJson('/api/v1/examinations/exams/wizard', $this->attendancePayload())->assertStatus(201);
        $config = MarkConfig::where('source', 'attendance')->where('class_config_id', $this->classA->id)->firstOrFail();

        $this->postJson('/api/v1/examinations/attendance-marks/compute', ['mark_config_id' => $config->id])
            ->assertOk()
            ->assertJsonPath('data.students', 1);

        $mark = Mark::where('mark_config_id', $config->id)->where('student_id', $student->id)->firstOrFail();
        $this->assertEqualsWithDelta(8, (float) $mark->obtained, 0.01);
    }

    public function test_approved_leave_is_excluded_rather_than_counted_as_absence(): void
    {
        $student = $this->enrol($this->classA, '1');
        // 4 present, 1 leave -> leave leaves the denominator, so this is 4/4 = full marks.
        $this->markAttendance($student, $this->classA, [
            1 => 'present', 2 => 'present', 3 => 'present', 4 => 'present', 5 => 'leave',
        ]);

        $this->postJson('/api/v1/examinations/exams/wizard', $this->attendancePayload())->assertStatus(201);
        $config = MarkConfig::where('source', 'attendance')->where('class_config_id', $this->classA->id)->firstOrFail();
        $this->postJson('/api/v1/examinations/attendance-marks/compute', ['mark_config_id' => $config->id])->assertOk();

        $this->assertEqualsWithDelta(10, (float) Mark::where('mark_config_id', $config->id)->first()->obtained, 0.01);
    }

    public function test_a_student_with_no_attendance_is_left_blank_not_zeroed(): void
    {
        $this->enrol($this->classA, '1');

        $this->postJson('/api/v1/examinations/exams/wizard', $this->attendancePayload())->assertStatus(201);
        $config = MarkConfig::where('source', 'attendance')->where('class_config_id', $this->classA->id)->firstOrFail();

        $this->postJson('/api/v1/examinations/attendance-marks/compute', ['mark_config_id' => $config->id])
            ->assertOk()
            ->assertJsonPath('data.students', 0)
            ->assertJsonPath('data.skipped_no_attendance', 1);

        $this->assertSame(0, Mark::where('mark_config_id', $config->id)->count());
    }

    public function test_computing_a_manual_component_is_refused(): void
    {
        $this->postJson('/api/v1/examinations/exams/wizard', $this->wizardPayload())->assertStatus(201);
        $manual = MarkConfig::where('source', 'manual')->firstOrFail();

        $this->postJson('/api/v1/examinations/attendance-marks/compute', ['mark_config_id' => $manual->id])
            ->assertStatus(422);
    }

    public function test_recomputing_overwrites_rather_than_duplicating(): void
    {
        $student = $this->enrol($this->classA, '1');
        $this->markAttendance($student, $this->classA, [1 => 'present', 2 => 'absent']);

        $this->postJson('/api/v1/examinations/exams/wizard', $this->attendancePayload())->assertStatus(201);
        $config = MarkConfig::where('source', 'attendance')->where('class_config_id', $this->classA->id)->firstOrFail();

        $this->postJson('/api/v1/examinations/attendance-marks/compute', ['mark_config_id' => $config->id])->assertOk();
        $this->postJson('/api/v1/examinations/attendance-marks/compute', ['mark_config_id' => $config->id])->assertOk();

        $this->assertSame(1, Mark::where('mark_config_id', $config->id)->count());
        $this->assertEqualsWithDelta(5, (float) Mark::where('mark_config_id', $config->id)->first()->obtained, 0.01);
    }

    // ---- Bulk component edit ------------------------------------------------------------

    private function createExam(): int
    {
        return $this->postJson('/api/v1/examinations/exams/wizard', $this->wizardPayload())
            ->assertStatus(201)->json('data.exam_id');
    }

    public function test_bulk_update_retargets_every_matching_component(): void
    {
        $examId = $this->createExam();

        $this->postJson('/api/v1/examinations/mark-configs/bulk-update', [
            'exam_id' => $examId,
            'short_code_id' => $this->written->id,
            'total_marks' => 80,
            'pass_mark' => 26,
        ])->assertOk()->assertJsonPath('data.updated', 4);

        $this->assertSame(4, MarkConfig::where('total_marks', 80)->count());
    }

    public function test_bulk_update_can_rename_the_component(): void
    {
        $examId = $this->createExam();

        $this->postJson('/api/v1/examinations/mark-configs/bulk-update', [
            'exam_id' => $examId,
            'short_code_id' => $this->written->id,
            'new_short_code_id' => $this->mcq->id,
        ])->assertOk()->assertJsonPath('data.updated', 4);

        $this->assertSame(4, MarkConfig::where('short_code_id', $this->mcq->id)->count());
    }

    public function test_bulk_update_skips_classes_whose_results_are_processed(): void
    {
        $examId = $this->createExam();

        StudentExamResult::create([
            'branch_id' => $this->branch->id,
            'student_id' => $this->enrol($this->classA, '1')->id,
            'exam_id' => $examId,
            'subject_id' => $this->bangla->id,
            'class_config_id' => $this->classA->id,
            'class_id' => $this->classA->class_id,
            'total_marks' => 100,
            'obtained_marks' => 70,
            'is_pass' => true,
            'is_absent' => false,
            'processed_at' => now(),
        ]);

        $response = $this->postJson('/api/v1/examinations/mark-configs/bulk-update', [
            'exam_id' => $examId,
            'short_code_id' => $this->written->id,
            'total_marks' => 50,
        ])->assertOk();

        // Class B updated; class A left alone because its results exist.
        $response->assertJsonPath('data.updated', 2);
        $this->assertCount(2, $response->json('data.skipped'));
        $this->assertStringContainsString('already processed', $response->json('data.skipped.0.reason'));
        $this->assertSame(2, MarkConfig::where('class_config_id', $this->classA->id)->where('total_marks', 100)->count());
    }

    public function test_bulk_update_skips_a_rename_that_would_clash(): void
    {
        $examId = $this->createExam();

        // Give Bangla in class A an MCQ component, so renaming Written -> MCQ collides there.
        MarkConfig::create([
            'branch_id' => $this->branch->id,
            'class_config_id' => $this->classA->id,
            'exam_id' => $examId,
            'subject_id' => $this->bangla->id,
            'short_code_id' => $this->mcq->id,
            'total_marks' => 20,
            'pass_mark' => 7,
            'status' => true,
        ]);

        $response = $this->postJson('/api/v1/examinations/mark-configs/bulk-update', [
            'exam_id' => $examId,
            'short_code_id' => $this->written->id,
            'new_short_code_id' => $this->mcq->id,
        ])->assertOk();

        $response->assertJsonPath('data.updated', 3);
        $this->assertStringContainsString('already used', $response->json('data.skipped.0.reason'));
    }

    public function test_bulk_update_needs_at_least_one_change(): void
    {
        $examId = $this->createExam();

        $this->postJson('/api/v1/examinations/mark-configs/bulk-update', [
            'exam_id' => $examId,
            'short_code_id' => $this->written->id,
        ])->assertStatus(422);
    }
}
