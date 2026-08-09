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
use App\Models\Examinations\StudentExamResult;
use App\Models\Examinations\StudentExamSummary;
use App\Models\Fees\FeeHead;
use App\Models\Fees\FeeSubHead;
use App\Models\Fees\StudentFee;
use App\Models\Organization;
use App\Models\Portal\PortalAccount;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * W9 release gate: "account A cannot read student B's results, dues, attendance or documents
 * through any endpoint or parameter."
 *
 * Two students in the same branch — the harder case, because branch scoping gives no protection
 * there and the portal_accounts link is the only thing standing between them. Every read endpoint
 * is exercised twice: once for the linked student, once with the other student's id pushed in.
 */
class PortalIsolationTest extends TestCase
{
    use RefreshDatabase;

    /** Every read endpoint the portal exposes. Kept as one list so a new one cannot be added without a test. */
    private const READ_ENDPOINTS = [
        '/api/v1/portal/profile',
        '/api/v1/portal/results',
        '/api/v1/portal/attendance',
        '/api/v1/portal/notices',
        '/api/v1/portal/routine',
        '/api/v1/portal/fees/dues',
        '/api/v1/portal/fees/collections',
        '/api/v1/portal/fees/payments',
    ];

    private Branch $branch;

    private Student $ana;      // the guardian's own child

    private Student $bilal;    // someone else's child, same branch

    private User $guardian;

    private ClassConfig $classConfig;

    private AcademicYear $year;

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
            'branch_id' => $this->branch->id, 'class_id' => $class->id, 'shift_id' => $shift->id, 'section_id' => $section->id,
        ]);
        $this->year = AcademicYear::create(['branch_id' => $this->branch->id, 'name' => '2026', 'is_current' => true]);

        $this->ana = $this->makeStudent('STU-ANA', 'Ana');
        $this->bilal = $this->makeStudent('STU-BILAL', 'Bilal');

        $this->guardian = $this->makePortalUser('guardian@test.local', $this->ana);
    }

    private function makeStudent(string $uid, string $name): Student
    {
        $student = Student::create([
            'branch_id' => $this->branch->id, 'student_uid' => $uid, 'name' => $name,
            'sex' => 'male', 'fathers_name' => 'Father', 'mothers_name' => 'Mother', 'status' => 'active',
        ]);

        Enrollment::create([
            'branch_id' => $this->branch->id, 'student_id' => $student->id, 'academic_year_id' => $this->year->id,
            'class_config_id' => $this->classConfig->id, 'roll' => $uid, 'is_current' => true,
        ]);

        return $student;
    }

    private function makePortalUser(string $email, Student ...$students): User
    {
        Permission::firstOrCreate(['name' => 'portal.access', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'Guardian', 'guard_name' => 'web']);
        $role->syncPermissions(['portal.access']);

        $user = User::factory()->create(['email' => $email, 'password' => Hash::make('password')]);
        $this->branch->users()->attach($user->id, ['is_default' => true]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $user->assignRole($role);

        foreach ($students as $student) {
            PortalAccount::create([
                'branch_id' => $this->branch->id, 'user_id' => $user->id,
                'student_id' => $student->id, 'relation' => 'father', 'status' => true,
            ]);
        }

        return $user;
    }

    private function giveBilalSomethingWorthStealing(): void
    {
        app(BranchContext::class)->set($this->branch->id);

        $exam = Exam::create(['branch_id' => $this->branch->id, 'name' => 'Half Yearly', 'serial' => 1]);
        StudentExamSummary::create([
            'branch_id' => $this->branch->id, 'student_id' => $this->bilal->id, 'exam_id' => $exam->id,
            'class_config_id' => $this->classConfig->id, 'total_marks' => 100, 'total_obtained' => 91,
            'gpa' => 5, 'is_pass' => true, 'class_position' => 1, 'processed_at' => now(),
        ]);

        StudentAttendance::create([
            'branch_id' => $this->branch->id, 'student_id' => $this->bilal->id,
            'class_config_id' => $this->classConfig->id, 'date' => now()->toDateString(), 'status' => 'absent',
        ]);

        $head = FeeHead::create(['branch_id' => $this->branch->id, 'name' => 'Tuition']);
        $subHead = FeeSubHead::create(['branch_id' => $this->branch->id, 'fee_head_id' => $head->id, 'name' => 'Monthly']);
        StudentFee::create([
            'branch_id' => $this->branch->id, 'student_id' => $this->bilal->id, 'class_config_id' => $this->classConfig->id,
            'fee_sub_head_id' => $subHead->id, 'academic_year_id' => $this->year->id, 'payable_amount' => 7777,
        ]);
    }

    // ---- The gate ------------------------------------------------------------------------

    public function test_every_portal_endpoint_refuses_another_students_id(): void
    {
        $this->giveBilalSomethingWorthStealing();
        $this->actingAs($this->guardian);

        foreach (self::READ_ENDPOINTS as $endpoint) {
            $this->getJson($endpoint.'?student_id='.$this->bilal->id)
                ->assertStatus(403, "{$endpoint} accepted another student's id");
        }
    }

    public function test_portal_responses_never_contain_another_students_data(): void
    {
        $this->giveBilalSomethingWorthStealing();
        $this->actingAs($this->guardian);

        foreach (self::READ_ENDPOINTS as $endpoint) {
            $body = $this->getJson($endpoint)->assertStatus(200)->getContent();

            $this->assertStringNotContainsString('Bilal', $body, "{$endpoint} leaked another student's name");
            $this->assertStringNotContainsString('STU-BILAL', $body, "{$endpoint} leaked another student's UID");
            $this->assertStringNotContainsString('7777', $body, "{$endpoint} leaked another student's dues");
        }
    }

    /**
     * The isolation tests above only ever asked "can they read someone else's?", so a broken
     * column name in the marksheet query passed every one of them and shipped as an endless
     * spinner in the app. This asks the other question: does their own result actually load?
     */
    public function test_a_guardian_reads_their_own_full_marksheet(): void
    {
        app(BranchContext::class)->set($this->branch->id);

        $exam = Exam::create(['branch_id' => $this->branch->id, 'name' => 'Half Yearly', 'serial' => 1]);
        $subject = Subject::create(['branch_id' => $this->branch->id, 'name' => 'Bangla 1st']);
        $grade = Grade::create([
            'branch_id' => $this->branch->id, 'class_id' => $this->classConfig->class_id,
            'name' => 'A+', 'grade_point' => 5, 'mark_from' => 80, 'mark_to' => 100, 'serial' => 1,
        ]);

        StudentExamSummary::create([
            'branch_id' => $this->branch->id, 'student_id' => $this->ana->id, 'exam_id' => $exam->id,
            'class_config_id' => $this->classConfig->id, 'total_marks' => 100, 'total_obtained' => 88,
            'gpa' => 5, 'is_pass' => true, 'class_position' => 2, 'processed_at' => now(),
        ]);
        StudentExamResult::create([
            'branch_id' => $this->branch->id, 'student_id' => $this->ana->id, 'exam_id' => $exam->id,
            'subject_id' => $subject->id, 'class_config_id' => $this->classConfig->id,
            'total_marks' => 100, 'obtained_marks' => 88, 'grade_id' => $grade->id, 'grade_point' => 5,
            'is_pass' => true, 'is_absent' => false, 'processed_at' => now(),
        ]);

        $this->actingAs($this->guardian);

        $this->getJson("/api/v1/portal/results/{$exam->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.exam_name', 'Half Yearly')
            ->assertJsonPath('data.class_position', 2)
            ->assertJsonCount(1, 'data.subjects')
            ->assertJsonPath('data.subjects.0.subject', 'Bangla 1st')
            ->assertJsonPath('data.subjects.0.grade', 'A+')
            ->assertJsonPath('data.subjects.0.grade_point', 5);
    }

    public function test_a_result_belonging_to_another_student_is_not_readable_by_exam_id(): void
    {
        $this->giveBilalSomethingWorthStealing();
        $this->actingAs($this->guardian);

        $examId = StudentExamSummary::withoutBranchScope()->where('student_id', $this->bilal->id)->value('exam_id');

        // The exam exists and is processed — but not for this student, so it is a 404 either way.
        $this->getJson("/api/v1/portal/results/{$examId}")->assertStatus(404);
    }

    public function test_a_payment_cannot_be_started_against_another_students_fee(): void
    {
        $this->giveBilalSomethingWorthStealing();
        $this->actingAs($this->guardian);

        $bilalsFee = StudentFee::withoutBranchScope()->where('student_id', $this->bilal->id)->firstOrFail();

        $this->postJson('/api/v1/portal/fees/pay', [
            'provider' => 'sslcommerz',
            'items' => [['student_fee_id' => $bilalsFee->id, 'amount' => 100]],
        ])->assertStatus(422);

        $this->assertDatabaseCount('payment_intents', 0);
    }

    public function test_a_login_with_no_portal_account_is_refused(): void
    {
        $stranger = $this->makePortalUser('stranger@test.local');   // role, but no linked student

        $this->actingAs($stranger);

        $this->getJson('/api/v1/portal/profile')->assertStatus(403);
    }

    public function test_staff_without_portal_access_cannot_use_the_portal(): void
    {
        $staff = User::factory()->create();
        $this->branch->users()->attach($staff->id, ['is_default' => true]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $staff->assignRole(Role::firstOrCreate(['name' => 'Accountant', 'guard_name' => 'web']));

        $this->actingAs($staff);

        $this->getJson('/api/v1/portal/profile')->assertStatus(403);
    }

    /**
     * The other half of isolation, and the half this suite originally missed:
     * not just "can a guardian read another student", but "what else can a
     * guardian reach at all".
     *
     * These endpoints carry no `permission:` gate — they were written when every
     * authenticated user was staff, and they served portal logins the branch's
     * fee totals and every colleague's name and email.
     */
    public function test_a_guardian_cannot_reach_the_staff_surface(): void
    {
        $this->actingAs($this->guardian);

        foreach ([
            '/api/v1/dashboard',          // branch-wide counts and today's collection
            '/api/v1/users',              // every member of staff, with emails
            '/api/v1/roles',
            '/api/v1/settings/branch',
            '/api/v1/settings/branches',
        ] as $endpoint) {
            $this->getJson($endpoint)->assertStatus(403, "{$endpoint} was readable by a guardian");
        }
    }

    /** A teacher whose child attends the school is both, and keeps their staff access. */
    public function test_a_staff_member_who_is_also_a_guardian_keeps_staff_access(): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        Permission::firstOrCreate(['name' => 'students.manage', 'guard_name' => 'web']);

        $teacherRole = Role::firstOrCreate(['name' => 'Teacher', 'guard_name' => 'web']);
        $teacherRole->syncPermissions(['students.manage', 'portal.access']);

        $this->guardian->syncRoles([$teacherRole]);

        $this->actingAs($this->guardian);

        $this->getJson('/api/v1/dashboard')->assertStatus(200);
        // …and the portal still works for their own child.
        $this->getJson('/api/v1/portal/profile')->assertStatus(200)->assertJsonPath('data.student.name', 'Ana');
    }

    public function test_the_portal_is_closed_to_anonymous_requests(): void
    {
        foreach (self::READ_ENDPOINTS as $endpoint) {
            $this->getJson($endpoint)->assertStatus(401, "{$endpoint} answered an unauthenticated request");
        }
    }

    /** A portal login in another branch must not see this branch's student, even if linked there. */
    public function test_a_link_in_another_branch_grants_nothing_here(): void
    {
        $otherBranch = Branch::create([
            'organization_id' => $this->branch->organization_id, 'name' => 'Second', 'code' => 'SEC',
        ]);

        $user = User::factory()->create();
        $otherBranch->users()->attach($user->id, ['is_default' => true]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($otherBranch->id);
        Permission::firstOrCreate(['name' => 'portal.access', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'Guardian', 'guard_name' => 'web']);
        $role->syncPermissions(['portal.access']);
        $user->assignRole($role);

        // A row pointing at Ana, but stamped with the other branch — the shape a mistake or an
        // injected row would take.
        PortalAccount::withoutBranchScope()->create([
            'branch_id' => $otherBranch->id, 'user_id' => $user->id,
            'student_id' => $this->ana->id, 'relation' => 'father', 'status' => true,
        ]);

        $this->actingAs($user);

        // Branch context is the other branch, so Ana's records are invisible: no student to read.
        $this->getJson('/api/v1/portal/profile')->assertStatus(404);
    }

    // ---- The portal itself works ----------------------------------------------------------

    public function test_a_guardian_sees_their_own_students_profile_and_dues(): void
    {
        app(BranchContext::class)->set($this->branch->id);
        $head = FeeHead::create(['branch_id' => $this->branch->id, 'name' => 'Tuition']);
        $subHead = FeeSubHead::create(['branch_id' => $this->branch->id, 'fee_head_id' => $head->id, 'name' => 'Monthly']);
        StudentFee::create([
            'branch_id' => $this->branch->id, 'student_id' => $this->ana->id, 'class_config_id' => $this->classConfig->id,
            'fee_sub_head_id' => $subHead->id, 'academic_year_id' => $this->year->id, 'payable_amount' => 1200,
        ]);

        $this->actingAs($this->guardian);

        $this->getJson('/api/v1/portal/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.student.name', 'Ana')
            ->assertJsonPath('data.enrollment.class_label', 'Six · A · Morning');

        $dues = $this->getJson('/api/v1/portal/fees/dues')->assertStatus(200)->json('data');
        $this->assertEqualsWithDelta(1200, (float) $dues['total_due'], 0.01);
    }

    /** Marks a teacher has entered but nobody has processed must not be visible. */
    public function test_only_processed_results_are_published_to_the_portal(): void
    {
        app(BranchContext::class)->set($this->branch->id);
        $exam = Exam::create(['branch_id' => $this->branch->id, 'name' => 'Half Yearly', 'serial' => 1]);
        StudentExamSummary::create([
            'branch_id' => $this->branch->id, 'student_id' => $this->ana->id, 'exam_id' => $exam->id,
            'class_config_id' => $this->classConfig->id, 'total_marks' => 100, 'total_obtained' => 80,
            'gpa' => 4, 'is_pass' => true, 'processed_at' => null,
        ]);

        $this->actingAs($this->guardian);

        $this->getJson('/api/v1/portal/results')->assertStatus(200)->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/portal/results/{$exam->id}")->assertStatus(404);
    }

    /** A guardian with two children switches between them by id — the one legitimate use. */
    public function test_a_guardian_can_switch_between_their_own_children(): void
    {
        $second = $this->makeStudent('STU-ZARA', 'Zara');
        PortalAccount::create([
            'branch_id' => $this->branch->id, 'user_id' => $this->guardian->id,
            'student_id' => $second->id, 'relation' => 'father', 'status' => true,
        ]);

        $this->actingAs($this->guardian);

        $this->getJson('/api/v1/portal/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.student.name', 'Ana')
            ->assertJsonCount(2, 'data.linked_students');

        $this->getJson('/api/v1/portal/profile?student_id='.$second->id)
            ->assertStatus(200)
            ->assertJsonPath('data.student.name', 'Zara');
    }

    /** Revoking access closes the door immediately, without deleting the login. */
    public function test_a_deactivated_link_loses_access(): void
    {
        PortalAccount::withoutBranchScope()->where('user_id', $this->guardian->id)->update(['status' => false]);

        $this->actingAs($this->guardian);

        $this->getJson('/api/v1/portal/profile')->assertStatus(403);
    }
}
