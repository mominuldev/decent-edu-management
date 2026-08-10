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
use App\Models\Examinations\Exam;
use App\Models\Examinations\Mark;
use App\Models\Examinations\MarkConfig;
use App\Models\Examinations\ShortCode;
use App\Models\Hr\Designation;
use App\Models\Hr\Employee;
use App\Models\Hr\SubjectTeacher;
use App\Models\Organization;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use App\Models\User;
use App\Support\BranchContext;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * W10 release gate: "only your own".
 *
 * Route middleware can say whether someone may enter marks; it cannot say *whose*. Every other
 * test in this suite acts as a Super Admin, who bypasses the Gate entirely — so these use a real
 * Teacher-role login, which is the only way to observe the policy at all.
 */
class TeachingPolicyTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private ClassConfig $mine;

    private ClassConfig $theirs;

    private Subject $maths;

    private Subject $english;

    private Exam $exam;

    private User $teacher;

    private Student $myStudent;

    private Student $theirStudent;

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
        $this->maths = Subject::create(['branch_id' => $this->branch->id, 'name' => 'Mathematics']);
        $this->english = Subject::create(['branch_id' => $this->branch->id, 'name' => 'English']);
        $this->exam = Exam::create(['branch_id' => $this->branch->id, 'name' => 'Half Yearly']);

        $designation = Designation::create(['branch_id' => $this->branch->id, 'name' => 'Assistant Teacher']);

        $this->teacher = $this->makeUser('teacher@example.com', 'Teacher', [
            'attendance.manage', 'examinations.manage',
        ]);

        $employee = Employee::create([
            'branch_id' => $this->branch->id, 'user_id' => $this->teacher->id, 'employee_uid' => 'T-1',
            'name' => 'Teacher One', 'employee_type' => 'teacher', 'designation_id' => $designation->id,
            'sex' => 'male', 'joining_date' => '2024-01-01',
        ]);

        // Teaches Maths in section A only, and is class teacher of section A only.
        SubjectTeacher::create([
            'branch_id' => $this->branch->id, 'employee_id' => $employee->id,
            'subject_id' => $this->maths->id, 'class_config_id' => $this->mine->id, 'is_active' => true,
        ]);
        ClassTeacherConfig::create([
            'branch_id' => $this->branch->id, 'class_config_id' => $this->mine->id, 'employee_id' => $employee->id,
        ]);

        [$this->myStudent, $this->theirStudent] = [
            $this->enrol('S-A', $this->mine, $year),
            $this->enrol('S-B', $this->theirs, $year),
        ];
    }

    private function makeUser(string $email, string $roleName, array $permissions): User
    {
        $user = User::create([
            'organization_id' => $this->branch->organization_id, 'name' => $roleName,
            'email' => $email, 'password' => 'password', 'status' => true,
        ]);
        $this->branch->users()->attach($user->id, ['is_default' => true]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $role->syncPermissions($permissions);
        $user->assignRole($role);

        return $user;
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

    private function markConfig(ClassConfig $config, Subject $subject): MarkConfig
    {
        return MarkConfig::create([
            'branch_id' => $this->branch->id, 'class_config_id' => $config->id, 'exam_id' => $this->exam->id,
            'subject_id' => $subject->id,
            'short_code_id' => ShortCode::firstOrCreate(['branch_id' => $this->branch->id, 'name' => 'Written'])->id,
            'total_marks' => 100, 'pass_mark' => 33, 'status' => true,
        ]);
    }

    private function saveMarks(User $as, MarkConfig $config, Student $student)
    {
        return $this->actingAs($as)->postJson('/api/v1/examinations/marks', [
            'exam_id' => $this->exam->id,
            'entries' => [[
                'student_id' => $student->id,
                'marks' => [['mark_config_id' => $config->id, 'obtained' => 55]],
            ]],
        ]);
    }

    public function test_a_teacher_can_enter_marks_for_a_subject_they_teach(): void
    {
        $config = $this->markConfig($this->mine, $this->maths);

        $this->saveMarks($this->teacher, $config, $this->myStudent)->assertStatus(200);
        $this->assertSame(1, Mark::count());
    }

    public function test_a_teacher_cannot_enter_marks_for_a_subject_they_do_not_teach(): void
    {
        $config = $this->markConfig($this->mine, $this->english);

        $this->saveMarks($this->teacher, $config, $this->myStudent)
            ->assertStatus(403)
            ->assertJsonPath('message', 'You can only enter marks for subjects you are assigned to teach.');

        $this->assertSame(0, Mark::count(), 'Nothing may be written when the submission is refused.');
    }

    public function test_a_teacher_cannot_enter_marks_for_their_own_subject_in_another_class(): void
    {
        $config = $this->markConfig($this->theirs, $this->maths);

        $this->saveMarks($this->teacher, $config, $this->theirStudent)->assertStatus(403);
        $this->assertSame(0, Mark::count());
    }

    /** All-or-nothing: one forbidden component refuses the whole submission. */
    public function test_a_mixed_submission_is_refused_entirely(): void
    {
        $allowed = $this->markConfig($this->mine, $this->maths);
        $forbidden = $this->markConfig($this->mine, $this->english);

        $this->actingAs($this->teacher)->postJson('/api/v1/examinations/marks', [
            'exam_id' => $this->exam->id,
            'entries' => [[
                'student_id' => $this->myStudent->id,
                'marks' => [
                    ['mark_config_id' => $allowed->id, 'obtained' => 55],
                    ['mark_config_id' => $forbidden->id, 'obtained' => 60],
                ],
            ]],
        ])->assertStatus(403);

        $this->assertSame(0, Mark::count());
    }

    /** `.configure` is the administrator signal — an exam controller fixes anyone's marks. */
    public function test_an_exam_controller_is_not_restricted_by_subject(): void
    {
        $controller = $this->makeUser('controller@example.com', 'Exam Controller', [
            'examinations.manage', 'examinations.configure',
        ]);
        $config = $this->markConfig($this->mine, $this->english);

        $this->saveMarks($controller, $config, $this->myStudent)->assertStatus(200);
        $this->assertSame(1, Mark::count());
    }

    /** A login with no employment record is an office user, not a teacher — ownership is moot. */
    public function test_a_login_with_no_employee_record_is_not_restricted(): void
    {
        $office = $this->makeUser('office@example.com', 'Office', ['examinations.manage']);
        $config = $this->markConfig($this->mine, $this->english);

        $this->saveMarks($office, $config, $this->myStudent)->assertStatus(200);
    }

    private function takeAttendance(User $as, ClassConfig $config, Student $student)
    {
        return $this->actingAs($as)->postJson('/api/v1/attendance/students/take', [
            'class_config_id' => $config->id,
            'date' => now()->toDateString(),
            'entries' => [['student_id' => $student->id, 'status' => 'present']],
        ]);
    }

    public function test_a_class_teacher_can_take_their_own_register(): void
    {
        $this->takeAttendance($this->teacher, $this->mine, $this->myStudent)->assertStatus(200);
    }

    public function test_a_teacher_cannot_take_a_register_for_another_class(): void
    {
        $this->takeAttendance($this->teacher, $this->theirs, $this->theirStudent)
            ->assertStatus(403)
            ->assertJsonPath('message', 'You can only take attendance for classes you are the class teacher of.');
    }

    /**
     * The dashboard is every member of staff's landing screen, so it carries no permission of its
     * own — the payload is filtered instead. A teacher sees the roll and the attendance; the money
     * is absent rather than the page being refused.
     */
    public function test_the_dashboard_withholds_money_figures_from_a_teacher(): void
    {
        $teacherView = $this->actingAs($this->teacher)->getJson('/api/v1/dashboard')
            ->assertStatus(200)->json('data');

        $this->assertArrayHasKey('total_students', $teacherView);
        $this->assertArrayHasKey('attendance_trend', $teacherView);
        $this->assertArrayNotHasKey('collection_today', $teacherView);
        $this->assertArrayNotHasKey('outstanding_dues', $teacherView);
        $this->assertArrayNotHasKey('collection_by_month', $teacherView);

        $accountant = $this->makeUser('acct@example.com', 'Accountant', ['fees.manage']);

        // The same cache entry must not leak the fuller payload back the other way, nor the
        // narrower one to someone entitled to it — filtering happens after the cache read.
        $accountantView = $this->actingAs($accountant)->getJson('/api/v1/dashboard')
            ->assertStatus(200)->json('data');

        $this->assertArrayHasKey('collection_today', $accountantView);
        $this->assertArrayHasKey('outstanding_dues', $accountantView);
    }

    /** `.manage` implies `.view` at the Gate, so no existing role breaks on the split. */
    public function test_manage_implies_view_without_the_view_grant_being_present(): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $this->teacher->unsetRelation('roles')->unsetRelation('permissions');

        $this->assertFalse(
            $this->teacher->getAllPermissions()->contains('name', 'attendance.view'),
            'The grant itself is deliberately absent — the implication is a runtime rule.',
        );
        $this->assertTrue($this->teacher->can('attendance.view'));
        $this->assertTrue($this->teacher->can('examinations.view'));

        // And it implies nothing it should not.
        $this->assertFalse($this->teacher->can('attendance.configure'));
        $this->assertFalse($this->teacher->can('fees.view'));
    }
}
