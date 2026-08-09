<?php

namespace Tests\Feature;

use App\Models\Academic\AcademicYear;
use App\Models\Academic\ClassConfig;
use App\Models\Academic\SchoolClass;
use App\Models\Academic\Section;
use App\Models\Academic\Shift;
use App\Models\Attendance\Holiday;
use App\Models\Attendance\StudentAttendance;
use App\Models\Branch;
use App\Models\Fees\FeeHead;
use App\Models\Fees\FeeSubHead;
use App\Models\Fees\StudentFee;
use App\Models\Organization;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The dashboard "needs attention" queue: what is outstanding for this branch today, and
 * — just as importantly — what it must stay quiet about.
 */
class DashboardAttentionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private ClassConfig $classConfig;

    private AcademicYear $year;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);

        $this->year = AcademicYear::create([
            'branch_id' => $this->branch->id, 'name' => '2026', 'is_current' => true,
        ]);
        $class = SchoolClass::create(['branch_id' => $this->branch->id, 'name' => 'Six']);
        $shift = Shift::create(['branch_id' => $this->branch->id, 'name' => 'Morning']);
        $section = Section::create(['branch_id' => $this->branch->id, 'name' => 'A']);
        $this->classConfig = ClassConfig::create([
            'branch_id' => $this->branch->id, 'class_id' => $class->id,
            'shift_id' => $shift->id, 'section_id' => $section->id,
        ]);

        $this->actingAsSuperAdmin($this->branch);
    }

    private function enrolStudent(string $name, string $roll): Student
    {
        $student = Student::create([
            'branch_id' => $this->branch->id,
            'student_uid' => 'S-'.$roll,
            'name' => $name,
            'sex' => 'male',
            'fathers_name' => 'Father of '.$name,
            'mothers_name' => 'Mother of '.$name,
            'status' => 'active',
        ]);

        Enrollment::create([
            'branch_id' => $this->branch->id,
            'student_id' => $student->id,
            'academic_year_id' => $this->year->id,
            'class_config_id' => $this->classConfig->id,
            'roll' => $roll,
            'is_current' => true,
        ]);

        return $student;
    }

    private function attention(): array
    {
        return $this->getJson('/api/v1/dashboard')->assertOk()->json('data.attention');
    }

    private function itemFor(string $key): ?array
    {
        return collect($this->attention())->firstWhere('key', $key);
    }

    public function test_flags_students_still_unmarked_today(): void
    {
        $this->enrolStudent('Rahim', '1');
        $this->enrolStudent('Karim', '2');

        $item = $this->itemFor('student-attendance');

        $this->assertNotNull($item);
        $this->assertSame(2, $item['count']);
        $this->assertSame('/attendance', $item['link']);
    }

    public function test_counts_only_the_students_left_unmarked(): void
    {
        $marked = $this->enrolStudent('Rahim', '1');
        $this->enrolStudent('Karim', '2');

        StudentAttendance::create([
            'branch_id' => $this->branch->id,
            'student_id' => $marked->id,
            'class_config_id' => $this->classConfig->id,
            'date' => now()->toDateString(),
            'status' => 'present',
        ]);

        $this->assertSame(1, $this->itemFor('student-attendance')['count']);
    }

    public function test_stays_quiet_once_every_student_is_marked(): void
    {
        $student = $this->enrolStudent('Rahim', '1');

        StudentAttendance::create([
            'branch_id' => $this->branch->id,
            'student_id' => $student->id,
            'class_config_id' => $this->classConfig->id,
            'date' => now()->toDateString(),
            'status' => 'present',
        ]);

        $this->assertNull($this->itemFor('student-attendance'));
    }

    public function test_does_not_ask_for_attendance_on_a_holiday(): void
    {
        $this->enrolStudent('Rahim', '1');

        Holiday::create([
            'branch_id' => $this->branch->id,
            'date' => now()->toDateString(),
            'title' => 'Victory Day',
            'type' => 'public',
            'status' => true,
        ]);

        $this->assertNull($this->itemFor('student-attendance'));
        $this->assertNull($this->itemFor('staff-attendance'));
    }

    public function test_flags_overdue_fees_as_critical_and_sorts_it_first(): void
    {
        $student = $this->enrolStudent('Rahim', '1');

        $head = FeeHead::create(['branch_id' => $this->branch->id, 'name' => 'Tuition']);
        $subHead = FeeSubHead::create([
            'branch_id' => $this->branch->id, 'fee_head_id' => $head->id, 'name' => 'January',
        ]);

        StudentFee::create([
            'branch_id' => $this->branch->id,
            'student_id' => $student->id,
            'class_config_id' => $this->classConfig->id,
            'academic_year_id' => $this->year->id,
            'fee_sub_head_id' => $subHead->id,
            'payable_amount' => 500,
            'due_date' => now()->subWeek()->toDateString(),
            'status' => 'due',
        ]);

        $attention = $this->attention();
        $overdue = collect($attention)->firstWhere('key', 'overdue-fees');

        $this->assertNotNull($overdue);
        $this->assertSame('critical', $overdue['severity']);
        $this->assertSame(1, $overdue['count']);
        // Critical outranks the outstanding-attendance warning also present here.
        $this->assertSame('overdue-fees', $attention[0]['key']);
    }

    public function test_does_not_flag_a_fee_that_is_not_yet_due(): void
    {
        $student = $this->enrolStudent('Rahim', '1');

        $head = FeeHead::create(['branch_id' => $this->branch->id, 'name' => 'Tuition']);
        $subHead = FeeSubHead::create([
            'branch_id' => $this->branch->id, 'fee_head_id' => $head->id, 'name' => 'January',
        ]);

        StudentFee::create([
            'branch_id' => $this->branch->id,
            'student_id' => $student->id,
            'class_config_id' => $this->classConfig->id,
            'academic_year_id' => $this->year->id,
            'fee_sub_head_id' => $subHead->id,
            'payable_amount' => 500,
            'due_date' => now()->addWeek()->toDateString(),
            'status' => 'due',
        ]);

        $this->assertNull($this->itemFor('overdue-fees'));
    }

    public function test_ignores_another_branch_work(): void
    {
        $other = Branch::create([
            'organization_id' => $this->branch->organization_id, 'name' => 'Second', 'code' => 'SEC',
        ]);
        Student::withoutGlobalScope('branch')->forceCreate([
            'branch_id' => $other->id,
            'student_uid' => 'S-OTHER',
            'name' => 'Outsider',
            'sex' => 'male',
            'fathers_name' => 'Father',
            'mothers_name' => 'Mother',
            'status' => 'active',
        ]);

        $this->assertNull($this->itemFor('student-attendance'));
    }
}
