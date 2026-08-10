<?php

namespace Tests\Feature;

use App\Models\Academic\AcademicYear;
use App\Models\Academic\ClassConfig;
use App\Models\Academic\SchoolClass;
use App\Models\Academic\Section;
use App\Models\Academic\Shift;
use App\Models\Attendance\StudentAttendance;
use App\Models\Branch;
use App\Models\Examinations\ClassTeacherConfig;
use App\Models\Hr\Designation;
use App\Models\Hr\Employee;
use App\Models\Organization;
use App\Models\Portal\PortalAccount;
use App\Models\Portal\PortalUser;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use App\Models\Students\StudentLeaveRequest;
use App\Models\User;
use App\Support\BranchContext;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * W15 release gate: a guardian asks, the class teacher decides, and an approval writes `leave`
 * into attendance — the status the table has always had and nothing ever set deliberately.
 */
class LeaveRequestTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private ClassConfig $mine;

    private ClassConfig $theirs;

    private Student $myStudent;

    private Student $otherStudent;

    private User $classTeacher;

    private PortalUser $guardian;

    protected function setUp(): void
    {
        parent::setUp();

        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);

        foreach (Permissions::all() as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }

        $class = SchoolClass::create(['branch_id' => $this->branch->id, 'name' => 'Six']);
        $shift = Shift::create(['branch_id' => $this->branch->id, 'name' => 'Morning']);
        $this->mine = ClassConfig::create([
            'branch_id' => $this->branch->id, 'class_id' => $class->id, 'shift_id' => $shift->id,
            'section_id' => Section::create(['branch_id' => $this->branch->id, 'name' => 'A'])->id,
        ]);
        $this->theirs = ClassConfig::create([
            'branch_id' => $this->branch->id, 'class_id' => $class->id, 'shift_id' => $shift->id,
            'section_id' => Section::create(['branch_id' => $this->branch->id, 'name' => 'B'])->id,
        ]);

        $year = AcademicYear::create(['branch_id' => $this->branch->id, 'name' => '2026', 'is_current' => true]);
        $this->myStudent = $this->enrol('S-A', $this->mine, $year);
        $this->otherStudent = $this->enrol('S-B', $this->theirs, $year);

        $this->classTeacher = User::create([
            'organization_id' => $org->id, 'name' => 'Class Teacher', 'email' => 'ct@example.com',
            'password' => 'password', 'status' => true,
        ]);
        $this->branch->users()->attach($this->classTeacher->id, ['is_default' => true]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $role = Role::firstOrCreate(['name' => 'Teacher', 'guard_name' => 'web']);
        $role->syncPermissions(['attendance.manage']);
        $this->classTeacher->assignRole($role);

        $employee = Employee::create([
            'branch_id' => $this->branch->id, 'user_id' => $this->classTeacher->id, 'employee_uid' => 'T-1',
            'name' => 'Class Teacher', 'employee_type' => 'teacher',
            'designation_id' => Designation::create(['branch_id' => $this->branch->id, 'name' => 'AT'])->id,
            'sex' => 'male', 'joining_date' => '2024-01-01',
        ]);
        // Class teacher of section A only.
        ClassTeacherConfig::create([
            'branch_id' => $this->branch->id, 'class_config_id' => $this->mine->id, 'employee_id' => $employee->id,
        ]);

        $this->guardian = PortalUser::create([
            'organization_id' => $org->id, 'branch_id' => $this->branch->id, 'type' => 'guardian',
            'username' => 'guardian', 'name' => 'Guardian', 'password' => 'password', 'status' => true,
        ]);
        PortalAccount::create([
            'branch_id' => $this->branch->id, 'portal_user_id' => $this->guardian->id,
            'student_id' => $this->myStudent->id, 'relation' => 'father', 'status' => true,
        ]);
    }

    private function enrol(string $uid, ClassConfig $config, AcademicYear $year): Student
    {
        $student = Student::create([
            'branch_id' => $this->branch->id, 'student_uid' => $uid, 'name' => "Student {$uid}",
            'sex' => 'male', 'fathers_name' => 'F', 'mothers_name' => 'M', 'status' => 'active',
        ]);
        Enrollment::create([
            'branch_id' => $this->branch->id, 'student_id' => $student->id, 'academic_year_id' => $year->id,
            'class_config_id' => $config->id, 'roll' => '1', 'is_current' => true,
        ]);

        return $student;
    }

    private function asGuardian(): self
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->guardian, 'portal');
    }

    private function asTeacher(): self
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->classTeacher);
    }

    private function request(array $overrides = [])
    {
        return $this->asGuardian()->postJson('/api/v1/portal/leave-requests', array_merge([
            'from_date' => now()->addDay()->toDateString(),
            'to_date' => now()->addDays(2)->toDateString(),
            'reason' => 'Family wedding out of town.',
        ], $overrides));
    }

    public function test_a_guardian_can_raise_a_request_without_naming_a_student(): void
    {
        $this->request()->assertStatus(201)->assertJsonPath('data.status', 'pending');

        $leave = StudentLeaveRequest::firstOrFail();
        $this->assertSame($this->myStudent->id, $leave->student_id, 'The subject comes from PortalContext.');
        $this->assertSame($this->guardian->id, $leave->portal_user_id);
    }

    public function test_a_guardian_only_sees_their_own_child_s_requests(): void
    {
        $this->request()->assertStatus(201);

        // A request belonging to a child this guardian has no link to.
        StudentLeaveRequest::create([
            'branch_id' => $this->branch->id, 'student_id' => $this->otherStudent->id,
            'from_date' => now()->toDateString(), 'to_date' => now()->toDateString(),
            'reason' => 'Not yours', 'status' => 'pending',
        ]);

        $rows = $this->asGuardian()->getJson('/api/v1/portal/leave-requests')->assertStatus(200)->json('data');

        $this->assertCount(1, $rows);
        $this->assertSame('Family wedding out of town.', $rows[0]['reason']);
    }

    public function test_a_second_overlapping_request_is_refused(): void
    {
        $this->request()->assertStatus(201);
        $this->request()->assertStatus(422);

        $this->assertSame(1, StudentLeaveRequest::count());
    }

    public function test_approving_writes_leave_into_attendance_for_every_day(): void
    {
        $id = $this->request()->json('data.id');

        $this->asTeacher()->postJson("/api/v1/attendance/leave-requests/{$id}/decide", [
            'status' => 'approved',
            'decision_note' => 'Have a good trip.',
        ])->assertStatus(200)->assertJsonPath('data.status', 'approved');

        // Two days inclusive.
        $this->assertSame(2, StudentAttendance::where('student_id', $this->myStudent->id)->count());
        $this->assertSame(
            ['leave', 'leave'],
            StudentAttendance::where('student_id', $this->myStudent->id)->pluck('status')->all(),
        );
    }

    /** An absence already recorded is exactly the row this decision should reclassify. */
    public function test_approving_reclassifies_a_day_already_marked_absent(): void
    {
        $day = now()->addDay()->toDateString();

        StudentAttendance::create([
            'branch_id' => $this->branch->id, 'student_id' => $this->myStudent->id,
            'class_config_id' => $this->mine->id, 'date' => $day, 'status' => 'absent',
        ]);

        $id = $this->request(['from_date' => $day, 'to_date' => $day])->json('data.id');

        $this->asTeacher()->postJson("/api/v1/attendance/leave-requests/{$id}/decide", ['status' => 'approved'])
            ->assertStatus(200);

        $this->assertSame(1, StudentAttendance::where('student_id', $this->myStudent->id)->count());
        $this->assertSame('leave', StudentAttendance::firstOrFail()->status);
    }

    public function test_rejecting_writes_no_attendance(): void
    {
        $id = $this->request()->json('data.id');

        $this->asTeacher()->postJson("/api/v1/attendance/leave-requests/{$id}/decide", [
            'status' => 'rejected', 'decision_note' => 'Exams that week.',
        ])->assertStatus(200);

        $this->assertSame(0, StudentAttendance::count());
        $this->assertSame('rejected', StudentLeaveRequest::firstOrFail()->status);
    }

    public function test_a_teacher_cannot_decide_leave_for_a_class_they_do_not_hold(): void
    {
        $leave = StudentLeaveRequest::create([
            'branch_id' => $this->branch->id, 'student_id' => $this->otherStudent->id,
            'from_date' => now()->addDay()->toDateString(), 'to_date' => now()->addDay()->toDateString(),
            'reason' => 'Another section', 'status' => 'pending',
        ]);

        $this->asTeacher()->postJson("/api/v1/attendance/leave-requests/{$leave->id}/decide", ['status' => 'approved'])
            ->assertStatus(403)
            ->assertJsonPath('message', 'You can only decide leave for classes you are the class teacher of.');

        $this->assertSame(0, StudentAttendance::count());
    }

    public function test_a_decided_request_cannot_be_decided_again(): void
    {
        $id = $this->request()->json('data.id');

        $this->asTeacher()->postJson("/api/v1/attendance/leave-requests/{$id}/decide", ['status' => 'approved'])->assertStatus(200);
        $this->asTeacher()->postJson("/api/v1/attendance/leave-requests/{$id}/decide", ['status' => 'rejected'])->assertStatus(422);
    }

    public function test_a_family_may_withdraw_a_pending_request_but_not_a_decided_one(): void
    {
        $id = $this->request()->json('data.id');

        $this->asGuardian()->deleteJson("/api/v1/portal/leave-requests/{$id}")->assertStatus(200);
        $this->assertSame(0, StudentLeaveRequest::count());

        $second = $this->request()->json('data.id');
        $this->asTeacher()->postJson("/api/v1/attendance/leave-requests/{$second}/decide", ['status' => 'approved'])->assertStatus(200);

        $this->asGuardian()->deleteJson("/api/v1/portal/leave-requests/{$second}")->assertStatus(422);
    }
}
