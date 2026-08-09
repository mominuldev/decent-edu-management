<?php

namespace Tests\Feature;

use App\Models\Academic\AcademicYear;
use App\Models\Academic\ClassConfig;
use App\Models\Academic\SchoolClass;
use App\Models\Academic\Section;
use App\Models\Academic\Shift;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Year rollover: promote, hold back, graduate, and refuse to move anyone unsafely. */
class StudentPromotionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private AcademicYear $y2026;

    private AcademicYear $y2027;

    private ClassConfig $six;

    private ClassConfig $seven;

    private Shift $shift;

    private Section $sectionA;

    private SchoolClass $classTen;

    protected function setUp(): void
    {
        parent::setUp();
        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);

        $b = $this->branch->id;
        $this->y2026 = AcademicYear::create(['branch_id' => $b, 'name' => '2026', 'is_current' => true, 'serial' => 1]);
        $this->y2027 = AcademicYear::create(['branch_id' => $b, 'name' => '2027', 'serial' => 2]);

        $classSix = SchoolClass::create(['branch_id' => $b, 'name' => 'Six', 'serial' => 1]);
        $classSeven = SchoolClass::create(['branch_id' => $b, 'name' => 'Seven', 'serial' => 2]);
        $this->classTen = SchoolClass::create(['branch_id' => $b, 'name' => 'Ten', 'serial' => 3]);

        $this->shift = Shift::create(['branch_id' => $b, 'name' => 'Day']);
        $this->sectionA = Section::create(['branch_id' => $b, 'name' => 'A']);

        $this->six = ClassConfig::create(['branch_id' => $b, 'class_id' => $classSix->id, 'shift_id' => $this->shift->id, 'section_id' => $this->sectionA->id]);
        $this->seven = ClassConfig::create(['branch_id' => $b, 'class_id' => $classSeven->id, 'shift_id' => $this->shift->id, 'section_id' => $this->sectionA->id]);

        $this->actingAsSuperAdmin($this->branch);
    }

    private function enrol(ClassConfig $cc, string $roll, string $status = 'active'): Student
    {
        $student = Student::create([
            'branch_id' => $this->branch->id,
            'student_uid' => 'S-'.$cc->id.'-'.$roll,
            'name' => 'Student '.$roll,
            'sex' => 'male',
            'fathers_name' => 'Father',
            'mothers_name' => 'Mother',
            'status' => $status,
        ]);

        Enrollment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $student->id,
            'academic_year_id' => $this->y2026->id,
            'class_config_id' => $cc->id,
            'roll' => $roll,
            'is_current' => true,
        ]);

        return $student;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'from_academic_year_id' => $this->y2026->id,
            'to_academic_year_id' => $this->y2027->id,
            'class_config_id' => $this->six->id,
        ], $overrides);
    }

    private function preview(array $overrides = []): array
    {
        return $this->postJson('/api/v1/students/migrate/preview', $this->payload($overrides))
            ->assertOk()->json('data');
    }

    // ---- Preview -----------------------------------------------------------------------

    public function test_preview_writes_nothing(): void
    {
        $this->enrol($this->six, '1');

        $data = $this->preview();

        $this->assertSame(1, $data['summary']['promote']);
        $this->assertSame(1, Enrollment::count());
    }

    public function test_preview_names_the_target_class(): void
    {
        $this->enrol($this->six, '1');

        $row = $this->preview()['rows'][0];

        $this->assertSame('promote', $row['action']);
        $this->assertStringContainsString('Seven', $row['to_class']);
    }

    // ---- Applying ----------------------------------------------------------------------

    public function test_promotion_moves_students_into_the_next_class_and_session(): void
    {
        $student = $this->enrol($this->six, '1');

        $this->postJson('/api/v1/students/migrate', $this->payload())->assertOk();

        $new = Enrollment::where('student_id', $student->id)->where('academic_year_id', $this->y2027->id)->firstOrFail();
        $this->assertSame($this->seven->id, $new->class_config_id);
        $this->assertTrue((bool) $new->is_current);

        $old = Enrollment::where('student_id', $student->id)->where('academic_year_id', $this->y2026->id)->firstOrFail();
        $this->assertFalse((bool) $old->is_current);
    }

    public function test_held_back_students_repeat_the_same_class(): void
    {
        $held = $this->enrol($this->six, '1');
        $this->enrol($this->six, '2');

        $this->postJson('/api/v1/students/migrate', $this->payload(['repeat_student_ids' => [$held->id]]))
            ->assertOk()
            ->assertJsonPath('data.promoted', 1)
            ->assertJsonPath('data.repeated', 1);

        $repeat = Enrollment::where('student_id', $held->id)->where('academic_year_id', $this->y2027->id)->firstOrFail();
        $this->assertSame($this->six->id, $repeat->class_config_id);
    }

    public function test_the_final_class_graduates_instead_of_promoting(): void
    {
        $ten = ClassConfig::create([
            'branch_id' => $this->branch->id, 'class_id' => $this->classTen->id,
            'shift_id' => $this->shift->id, 'section_id' => $this->sectionA->id,
        ]);
        $student = $this->enrol($ten, '1');

        $this->postJson('/api/v1/students/migrate', $this->payload(['class_config_id' => $ten->id]))
            ->assertOk()
            ->assertJsonPath('data.graduated', 1)
            ->assertJsonPath('data.promoted', 0);

        $this->assertSame('passed_out', $student->fresh()->status);
        $this->assertSame(0, Enrollment::where('academic_year_id', $this->y2027->id)->count());
    }

    public function test_a_student_is_blocked_when_the_next_class_has_no_matching_section(): void
    {
        $sectionB = Section::create(['branch_id' => $this->branch->id, 'name' => 'B']);
        $sixB = ClassConfig::create([
            'branch_id' => $this->branch->id, 'class_id' => $this->six->class_id,
            'shift_id' => $this->shift->id, 'section_id' => $sectionB->id,
        ]);
        $this->enrol($sixB, '1');

        $data = $this->preview(['class_config_id' => $sixB->id]);

        $this->assertSame(1, $data['summary']['blocked']);
        $this->assertStringContainsString('no matching shift and section', $data['rows'][0]['reason']);
    }

    public function test_an_inactive_student_is_blocked(): void
    {
        $this->enrol($this->six, '1', status: 'left');

        $data = $this->preview();

        $this->assertSame(1, $data['summary']['blocked']);
        $this->assertStringContainsString('not active', $data['rows'][0]['reason']);
    }

    public function test_running_twice_is_a_no_op(): void
    {
        $this->enrol($this->six, '1');

        $this->postJson('/api/v1/students/migrate', $this->payload())->assertOk();

        // The first run closed the source enrollment, so the second sees nobody left to move.
        $second = $this->postJson('/api/v1/students/migrate', $this->payload())->assertOk()->json('data');

        $this->assertSame(0, $second['promoted']);
        $this->assertSame(1, Enrollment::where('academic_year_id', $this->y2027->id)->count());
    }

    public function test_a_student_already_in_the_target_session_is_blocked(): void
    {
        $student = $this->enrol($this->six, '1');

        // Enrolled into 2027 by some other route while their 2026 row is still current.
        Enrollment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $student->id,
            'academic_year_id' => $this->y2027->id,
            'class_config_id' => $this->seven->id,
            'roll' => '5',
            'is_current' => true,
        ]);

        $data = $this->preview();

        $this->assertSame(1, $data['summary']['blocked']);
        $this->assertStringContainsString('Already enrolled', $data['rows'][0]['reason']);
    }

    public function test_the_same_session_cannot_be_both_source_and_target(): void
    {
        $this->enrol($this->six, '1');

        $this->postJson('/api/v1/students/migrate', $this->payload(['to_academic_year_id' => $this->y2026->id]))
            ->assertStatus(422);
    }

    public function test_a_roll_clash_in_the_target_class_does_not_abort_the_rollover(): void
    {
        $student = $this->enrol($this->six, '1');

        // Someone already holds roll 1 in Seven for 2027.
        $other = $this->enrol($this->seven, '9');
        Enrollment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $other->id,
            'academic_year_id' => $this->y2027->id,
            'class_config_id' => $this->seven->id,
            'roll' => '1',
            'is_current' => true,
        ]);

        $this->postJson('/api/v1/students/migrate', $this->payload())
            ->assertOk()
            ->assertJsonPath('data.promoted', 1);

        $moved = Enrollment::where('student_id', $student->id)->where('academic_year_id', $this->y2027->id)->firstOrFail();
        $this->assertNotSame('1', $moved->roll);
    }
}
