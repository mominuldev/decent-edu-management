<?php

namespace Tests\Feature;

use App\Models\Academic\AcademicYear;
use App\Models\Academic\ClassConfig;
use App\Models\Academic\SchoolClass;
use App\Models\Academic\Section;
use App\Models\Academic\Shift;
use App\Models\Admissions\AdmissionApplication;
use App\Models\Admissions\AdmissionYear;
use App\Models\Attendance\StudentAttendance;
use App\Models\Branch;
use App\Models\Cms\Notice;
use App\Models\Fees\FeeCollection;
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
 * W1 release gate: every figure the dashboard draws comes from this branch's own data.
 *
 * The charts used to be rendered from `resources/js/data/dashboard.ts`, a checked-in fixture that
 * told every branch it had 1,284 students and had collected ৳184,500 today. These assertions are
 * what stop that returning: a branch with three students must say three.
 */
class DashboardMetricsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private ClassConfig $classConfig;

    private AcademicYear $year;

    private FeeHead $head;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);

        $this->year = AcademicYear::create(['branch_id' => $this->branch->id, 'name' => '2026', 'is_current' => true]);
        $class = SchoolClass::create(['branch_id' => $this->branch->id, 'name' => 'Six', 'serial' => 1]);
        $shift = Shift::create(['branch_id' => $this->branch->id, 'name' => 'Morning']);
        $section = Section::create(['branch_id' => $this->branch->id, 'name' => 'A']);
        $this->classConfig = ClassConfig::create([
            'branch_id' => $this->branch->id, 'class_id' => $class->id,
            'shift_id' => $shift->id, 'section_id' => $section->id,
        ]);
        $this->head = FeeHead::create(['branch_id' => $this->branch->id, 'name' => 'Tuition']);

        $this->actingAsSuperAdmin($this->branch);
    }

    private function student(string $uid, string $sex = 'male'): Student
    {
        $student = Student::create([
            'branch_id' => $this->branch->id, 'student_uid' => $uid, 'name' => 'S '.$uid,
            'sex' => $sex, 'fathers_name' => 'F', 'mothers_name' => 'M', 'status' => 'active',
        ]);
        Enrollment::create([
            'branch_id' => $this->branch->id, 'student_id' => $student->id,
            'academic_year_id' => $this->year->id, 'class_config_id' => $this->classConfig->id,
            'roll' => $uid, 'is_current' => true,
        ]);

        return $student;
    }

    private function dashboard(): array
    {
        return $this->getJson('/api/v1/dashboard')->assertStatus(200)->json('data');
    }

    public function test_counters_reflect_this_branch_and_nothing_else(): void
    {
        $a = $this->student('1', 'male');
        $b = $this->student('2', 'female');
        $this->student('3', 'female');

        StudentAttendance::create([
            'branch_id' => $this->branch->id, 'student_id' => $a->id,
            'class_config_id' => $this->classConfig->id, 'date' => now()->toDateString(), 'status' => 'present',
        ]);
        StudentAttendance::create([
            'branch_id' => $this->branch->id, 'student_id' => $b->id,
            'class_config_id' => $this->classConfig->id, 'date' => now()->toDateString(), 'status' => 'absent',
        ]);

        FeeCollection::create([
            'branch_id' => $this->branch->id, 'student_id' => $a->id, 'receipt_no' => 'RCPT-000001',
            'collected_at' => now(), 'total_amount' => 250, 'payment_method' => 'cash',
        ]);

        $data = $this->dashboard();

        $this->assertSame(3, $data['total_students']);
        $this->assertSame(1, $data['present_today']);
        $this->assertSame(1, $data['absent_today']);
        $this->assertEqualsWithDelta(250, $data['collection_today'], 0.01);
    }

    public function test_outstanding_dues_nets_off_waivers_and_payments(): void
    {
        $student = $this->student('1');
        $subHead = FeeSubHead::create([
            'branch_id' => $this->branch->id, 'fee_head_id' => $this->head->id, 'name' => 'Monthly',
        ]);

        StudentFee::create([
            'branch_id' => $this->branch->id, 'student_id' => $student->id,
            'class_config_id' => $this->classConfig->id, 'fee_sub_head_id' => $subHead->id,
            'academic_year_id' => $this->year->id, 'payable_amount' => 1000,
            'fine_amount' => 50, 'waiver_amount' => 200, 'paid_amount' => 100, 'status' => 'partial',
        ]);

        // 1000 + 50 - 200 - 100
        $this->assertEqualsWithDelta(750, $this->dashboard()['outstanding_dues'], 0.01);
    }

    public function test_enrollment_by_class_splits_by_sex(): void
    {
        $this->student('1', 'male');
        $this->student('2', 'male');
        $this->student('3', 'female');

        $rows = $this->dashboard()['enrollment_by_class'];

        $this->assertCount(1, $rows);
        $this->assertSame('Six', $rows[0]['class']);
        $this->assertSame(2, $rows[0]['boys']);
        $this->assertSame(1, $rows[0]['girls']);
    }

    /** A day nobody marked is left out of the series rather than drawn as a zero-attendance day. */
    public function test_attendance_trend_only_covers_days_that_were_marked(): void
    {
        $student = $this->student('1');

        foreach ([2, 5] as $daysAgo) {
            StudentAttendance::create([
                'branch_id' => $this->branch->id, 'student_id' => $student->id,
                'class_config_id' => $this->classConfig->id,
                'date' => now()->subDays($daysAgo)->toDateString(), 'status' => 'present',
            ]);
        }

        $trend = $this->dashboard()['attendance_trend'];

        $this->assertCount(2, $trend);
        $this->assertSame(now()->subDays(5)->toDateString(), $trend[0]['date'], 'Oldest first.');
        $this->assertSame(1, $trend[0]['present']);
    }

    public function test_collection_by_month_is_grouped_and_ordered(): void
    {
        $student = $this->student('1');

        foreach ([['RCPT-000001', 0, 100], ['RCPT-000002', 0, 50], ['RCPT-000003', 1, 400]] as [$no, $monthsAgo, $amount]) {
            FeeCollection::create([
                'branch_id' => $this->branch->id, 'student_id' => $student->id, 'receipt_no' => $no,
                'collected_at' => now()->startOfMonth()->subMonths($monthsAgo)->addDays(2),
                'total_amount' => $amount, 'payment_method' => 'cash',
            ]);
        }

        $months = $this->dashboard()['collection_by_month'];

        $this->assertCount(2, $months);
        $this->assertSame(now()->subMonth()->format('Y-m'), $months[0]['month'], 'Oldest first.');
        $this->assertEqualsWithDelta(400, $months[0]['amount'], 0.01);
        $this->assertEqualsWithDelta(150, $months[1]['amount'], 0.01);
    }

    /**
     * The "latest" lists must be exercised with rows in them, not only empty.
     *
     * This test exists because of a bug that shipped: `recentAdmissions()` selected a column name
     * that does not exist (`applicant_name` — the column is `name`). The empty-branch assertion
     * below passed anyway, because **SQLite silently accepts a SELECT naming an unknown column
     * when the table has no rows** and returns `[]`. MySQL rejects it outright, so the endpoint
     * 500'd the moment a real database had an application in it. The suite runs on SQLite and
     * production runs on MySQL, so an empty-table assertion is not evidence a query is valid.
     */
    public function test_the_latest_lists_are_exercised_with_real_rows(): void
    {
        $student = $this->student('1');

        $year = AdmissionYear::create([
            'branch_id' => $this->branch->id, 'academic_year_id' => $this->year->id,
            'title' => 'Admission 2026', 'status' => 'open',
        ]);
        AdmissionApplication::create([
            'branch_id' => $this->branch->id, 'admission_year_id' => $year->id,
            'class_config_id' => $this->classConfig->id, 'application_no' => 'APP-1',
            'name' => 'Applicant One', 'sex' => 'male',
            'fathers_name' => 'F', 'mothers_name' => 'M', 'status' => 'pending',
        ]);

        Notice::create([
            'branch_id' => $this->branch->id, 'title' => 'Exam routine published',
            'slug' => 'exam-routine-published', 'status' => 'published',
            'notice_date' => now()->toDateString(), 'published_at' => now(),
        ]);

        $data = $this->dashboard();

        $this->assertCount(1, $data['recent_admissions']);
        $this->assertSame('Applicant One', $data['recent_admissions'][0]['name']);
        $this->assertSame('pending', $data['recent_admissions'][0]['status']);

        $this->assertCount(1, $data['notices']);
        $this->assertSame('Exam routine published', $data['notices'][0]['title']);

        // Silence the unused-variable warning while keeping the enrolment the branch needs.
        $this->assertNotNull($student->id);
    }

    /** A branch with no history reports emptiness, which is what the fixture never could. */
    public function test_an_empty_branch_reports_zeros_rather_than_sample_data(): void
    {
        $data = $this->dashboard();

        $this->assertSame(0, $data['total_students']);
        $this->assertEqualsWithDelta(0, $data['collection_today'], 0.01);
        $this->assertEqualsWithDelta(0, $data['outstanding_dues'], 0.01);
        $this->assertSame([], $data['attendance_trend']);
        $this->assertSame([], $data['collection_by_month']);
        $this->assertSame([], $data['enrollment_by_class']);
        $this->assertSame([], $data['notices']);
        $this->assertSame([], $data['upcoming_exams']);
        $this->assertSame([], $data['recent_admissions']);
    }
}
