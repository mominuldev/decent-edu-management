<?php

namespace Tests\Feature;

use App\Models\Academic\AcademicYear;
use App\Models\Academic\ClassConfig;
use App\Models\Academic\SchoolClass;
use App\Models\Academic\Section;
use App\Models\Academic\Shift;
use App\Models\Academic\Subject;
use App\Models\Branch;
use App\Models\Examinations\ClassTeacherConfig;
use App\Models\Hr\Designation;
use App\Models\Hr\Employee;
use App\Models\Hr\SubjectTeacher;
use App\Models\Organization;
use App\Models\Routines\ClassRoutine;
use App\Models\Routines\Period;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * W5 release gate: a teacher can act as themselves.
 *
 * Before `employees.user_id` existed the two halves never met — "Teacher" was a seeded role and
 * teachers were assigned to subjects, routines and classes, but nothing could resolve an Employee
 * from the authenticated user. The critical property asserted here is that none of these routes
 * accepts an employee id: what they return is decided by the session, so there is no parameter
 * that could widen it.
 */
class TeacherSelfServiceTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private ClassConfig $mine;

    private ClassConfig $theirs;

    private Subject $subject;

    private Employee $me;

    private User $myLogin;

    protected function setUp(): void
    {
        parent::setUp();

        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);

        $class = SchoolClass::create(['branch_id' => $this->branch->id, 'name' => 'Six']);
        $shift = Shift::create(['branch_id' => $this->branch->id, 'name' => 'Morning']);
        $a = Section::create(['branch_id' => $this->branch->id, 'name' => 'A']);
        $b = Section::create(['branch_id' => $this->branch->id, 'name' => 'B']);

        $this->mine = ClassConfig::create([
            'branch_id' => $this->branch->id, 'class_id' => $class->id, 'shift_id' => $shift->id, 'section_id' => $a->id,
        ]);
        $this->theirs = ClassConfig::create([
            'branch_id' => $this->branch->id, 'class_id' => $class->id, 'shift_id' => $shift->id, 'section_id' => $b->id,
        ]);

        $year = AcademicYear::create(['branch_id' => $this->branch->id, 'name' => '2026', 'is_current' => true]);
        $this->subject = Subject::create(['branch_id' => $this->branch->id, 'name' => 'Mathematics']);
        $designation = Designation::create(['branch_id' => $this->branch->id, 'name' => 'Assistant Teacher']);

        $this->myLogin = User::create([
            'organization_id' => $org->id, 'name' => 'Teacher One',
            'email' => 'teacher.one@example.com', 'password' => 'password', 'status' => true,
        ]);
        $this->branch->users()->attach($this->myLogin->id, ['is_default' => true]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $this->myLogin->assignRole(Role::firstOrCreate(['name' => 'Teacher', 'guard_name' => 'web']));

        $this->me = Employee::create([
            'branch_id' => $this->branch->id, 'user_id' => $this->myLogin->id,
            'employee_uid' => 'T-001', 'name' => 'Teacher One', 'employee_type' => 'teacher',
            'designation_id' => $designation->id, 'sex' => 'male', 'joining_date' => '2024-01-01',
        ]);

        $other = Employee::create([
            'branch_id' => $this->branch->id, 'employee_uid' => 'T-002', 'name' => 'Teacher Two',
            'employee_type' => 'teacher', 'designation_id' => $designation->id,
            'sex' => 'female', 'joining_date' => '2024-01-01',
        ]);

        // I teach section A; my colleague teaches section B.
        SubjectTeacher::create([
            'branch_id' => $this->branch->id, 'employee_id' => $this->me->id,
            'subject_id' => $this->subject->id, 'class_config_id' => $this->mine->id, 'is_active' => true,
        ]);
        SubjectTeacher::create([
            'branch_id' => $this->branch->id, 'employee_id' => $other->id,
            'subject_id' => $this->subject->id, 'class_config_id' => $this->theirs->id, 'is_active' => true,
        ]);

        ClassTeacherConfig::create(['branch_id' => $this->branch->id, 'class_config_id' => $this->mine->id, 'employee_id' => $this->me->id]);

        $period = Period::create([
            'branch_id' => $this->branch->id, 'shift_id' => $shift->id, 'name' => 'Period 1',
            'start_time' => '09:00', 'end_time' => '09:45',
        ]);
        ClassRoutine::create([
            'branch_id' => $this->branch->id, 'class_config_id' => $this->mine->id, 'period_id' => $period->id,
            'day_of_week' => (int) now()->format('w'), 'subject_id' => $this->subject->id, 'employee_id' => $this->me->id,
        ]);
        ClassRoutine::create([
            'branch_id' => $this->branch->id, 'class_config_id' => $this->theirs->id, 'period_id' => $period->id,
            'day_of_week' => (int) now()->format('w'), 'subject_id' => $this->subject->id, 'employee_id' => $other->id,
        ]);

        foreach ([[$this->mine, 'S-A'], [$this->theirs, 'S-B']] as [$config, $uid]) {
            $student = Student::create([
                'branch_id' => $this->branch->id, 'student_uid' => $uid, 'name' => "Student {$uid}",
                'sex' => 'male', 'fathers_name' => 'F', 'mothers_name' => 'M', 'status' => 'active',
            ]);
            Enrollment::create([
                'branch_id' => $this->branch->id, 'student_id' => $student->id, 'academic_year_id' => $year->id,
                'class_config_id' => $config->id, 'roll' => '1', 'is_current' => true,
            ]);
        }
    }

    public function test_a_teacher_sees_only_their_own_classes(): void
    {
        $rows = $this->actingAs($this->myLogin)->getJson('/api/v1/me/classes')
            ->assertStatus(200)->json('data');

        $this->assertCount(1, $rows);
        $this->assertSame($this->mine->id, $rows[0]['class_config_id']);
        $this->assertTrue($rows[0]['is_class_teacher']);
        $this->assertSame(1, $rows[0]['student_count']);
        $this->assertSame('Mathematics', $rows[0]['subjects'][0]['name']);
    }

    /**
     * Being class teacher of a form you teach no subject in is an ordinary arrangement.
     *
     * Reading only `subject_teacher` left such a class out of "my classes" while
     * `attendance/pending` still asked for its register — so the teacher home offered work for a
     * class that did not appear in the list above it. Found by running against seeded data, where
     * exactly that combination came up.
     */
    public function test_a_class_taught_no_subject_in_still_appears_when_i_am_its_class_teacher(): void
    {
        // Class teacher of section B, but teaching no subject there.
        ClassTeacherConfig::create([
            'branch_id' => $this->branch->id,
            'class_config_id' => $this->theirs->id,
            'employee_id' => $this->me->id,
        ]);

        $rows = collect($this->actingAs($this->myLogin)->getJson('/api/v1/me/classes')
            ->assertStatus(200)->json('data'));

        $this->assertCount(2, $rows);

        $classTeacherOnly = $rows->firstWhere('class_config_id', $this->theirs->id);
        $this->assertNotNull($classTeacherOnly, 'A class-teacher-only class must still be listed.');
        $this->assertTrue($classTeacherOnly['is_class_teacher']);
        $this->assertSame([], $classTeacherOnly['subjects'], 'With no subject assignment, the list is empty.');
        $this->assertSame(1, $classTeacherOnly['student_count']);

        // And it is the same set the pending-register list draws from.
        $pending = collect($this->actingAs($this->myLogin)->getJson('/api/v1/me/attendance/pending')
            ->assertStatus(200)->json('data'))->pluck('class_config_id');

        foreach ($pending as $id) {
            $this->assertTrue($rows->contains('class_config_id', $id), "Class {$id} owes a register but is not in my classes.");
        }
    }

    public function test_the_routine_needs_no_employee_id(): void
    {
        $rows = $this->actingAs($this->myLogin)->getJson('/api/v1/me/routine')
            ->assertStatus(200)->json('data');

        $this->assertCount(1, $rows, 'A teacher must not see a colleague’s periods.');
        $this->assertSame($this->mine->id, $rows[0]['class_config_id']);
    }

    /**
     * The whole point of the shape: passing someone else's id changes nothing, because no route
     * here reads one.
     */
    public function test_naming_another_employee_cannot_widen_the_result(): void
    {
        $other = Employee::where('employee_uid', 'T-002')->firstOrFail();

        $rows = $this->actingAs($this->myLogin)
            ->getJson("/api/v1/me/classes?employee_id={$other->id}")
            ->assertStatus(200)->json('data');

        $this->assertCount(1, $rows);
        $this->assertSame($this->mine->id, $rows[0]['class_config_id']);
    }

    public function test_pending_attendance_covers_only_classes_i_am_class_teacher_of(): void
    {
        $rows = $this->actingAs($this->myLogin)->getJson('/api/v1/me/attendance/pending')
            ->assertStatus(200)->json('data');

        $this->assertCount(1, $rows);
        $this->assertSame($this->mine->id, $rows[0]['class_config_id']);
        $this->assertSame(1, $rows[0]['remaining']);
    }

    public function test_a_login_with_no_employment_record_is_told_so_plainly(): void
    {
        $orphan = User::create([
            'organization_id' => $this->branch->organization_id, 'name' => 'Office',
            'email' => 'office@example.com', 'password' => 'password', 'status' => true,
        ]);
        $this->branch->users()->attach($orphan->id, ['is_default' => true]);

        // 409 rather than 404 — the exception handler flattens every 404 to "Resource not found.",
        // and the entire value of this response is naming what an administrator should do.
        $this->actingAs($orphan)->getJson('/api/v1/me/classes')
            ->assertStatus(409)
            ->assertJsonPath('message', 'This login is not linked to an employee record in this branch. Ask an administrator to link it.');
    }

    public function test_creating_a_teacher_can_issue_a_login_without_ever_showing_a_password(): void
    {
        Notification::fake();
        $admin = $this->actingAsSuperAdmin($this->branch);
        Role::firstOrCreate(['name' => 'Teacher', 'guard_name' => 'web']);
        $designation = Designation::firstOrFail();

        $response = $this->actingAs($admin)->postJson('/api/v1/hr/teachers', [
            'employee_uid' => 'T-500',
            'name' => 'New Teacher',
            'designation_id' => $designation->id,
            'sex' => 'female',
            'joining_date' => '2026-01-01',
            'create_login' => true,
            'login_email' => 'new.teacher@example.com',
            'login_role' => 'Teacher',
        ])->assertStatus(201);

        $employee = Employee::where('employee_uid', 'T-500')->firstOrFail();
        $this->assertNotNull($employee->user_id, 'The employee should be linked to its new login.');

        $user = User::findOrFail($employee->user_id);
        $this->assertTrue($user->must_reset_password);
        $this->assertTrue($user->canAccessBranch($this->branch->id));

        // The invitation is the credential path — nothing reusable is returned anywhere.
        $this->assertStringNotContainsString('password', strtolower($response->json('message')));
        $this->assertNull($response->json('data.temporary_password'));

        // And the new login can immediately use the self-service surface.
        $this->actingAs($user)->getJson('/api/v1/me/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.employee.employee_uid', 'T-500');
    }

    public function test_issuing_a_login_twice_does_not_create_a_second_account(): void
    {
        $admin = $this->actingAsSuperAdmin($this->branch);

        $this->actingAs($admin)->patchJson("/api/v1/hr/teachers/{$this->me->id}", [
            'create_login' => true,
            'login_email' => 'should.not.be.used@example.com',
            'login_role' => 'Teacher',
        ])->assertStatus(200);

        $this->assertSame($this->myLogin->id, $this->me->fresh()->user_id);
        $this->assertNull(User::where('email', 'should.not.be.used@example.com')->first());
    }
}
