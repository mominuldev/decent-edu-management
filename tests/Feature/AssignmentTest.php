<?php

namespace Tests\Feature;

use App\Models\Academic\AcademicYear;
use App\Models\Academic\ClassConfig;
use App\Models\Academic\SchoolClass;
use App\Models\Academic\Section;
use App\Models\Academic\Shift;
use App\Models\Academic\Subject;
use App\Models\Assignments\Assignment;
use App\Models\Assignments\AssignmentSubmission;
use App\Models\Branch;
use App\Models\Hr\Designation;
use App\Models\Hr\Employee;
use App\Models\Hr\SubjectTeacher;
use App\Models\Organization;
use App\Models\Portal\PortalAccount;
use App\Models\Portal\PortalUser;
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
 * W12 release gate: a teacher publishes homework to one class, and only guardians of students in
 * that class can see it — with the portal isolation guarantee intact.
 */
class AssignmentTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private ClassConfig $mine;

    private ClassConfig $theirs;

    private Subject $maths;

    private Subject $english;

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

        $this->teacher = User::create([
            'organization_id' => $org->id, 'name' => 'Teacher', 'email' => 't@example.com',
            'password' => 'password', 'status' => true,
        ]);
        $this->branch->users()->attach($this->teacher->id, ['is_default' => true]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $role = Role::firstOrCreate(['name' => 'Teacher', 'guard_name' => 'web']);
        $role->syncPermissions(['assignments.manage', 'examinations.manage']);
        $this->teacher->assignRole($role);

        $employee = Employee::create([
            'branch_id' => $this->branch->id, 'user_id' => $this->teacher->id, 'employee_uid' => 'T-1',
            'name' => 'Teacher One', 'employee_type' => 'teacher',
            'designation_id' => Designation::create(['branch_id' => $this->branch->id, 'name' => 'AT'])->id,
            'sex' => 'male', 'joining_date' => '2024-01-01',
        ]);
        SubjectTeacher::create([
            'branch_id' => $this->branch->id, 'employee_id' => $employee->id,
            'subject_id' => $this->maths->id, 'class_config_id' => $this->mine->id, 'is_active' => true,
        ]);

        $this->myStudent = $this->enrol('S-A', $this->mine, $year);
        $this->theirStudent = $this->enrol('S-B', $this->theirs, $year);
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

    private function guardianFor(Student $student, string $username): PortalUser
    {
        $portalUser = PortalUser::create([
            'organization_id' => $this->branch->organization_id, 'branch_id' => $this->branch->id,
            'type' => 'guardian', 'username' => $username, 'name' => 'Guardian',
            'password' => 'password', 'status' => true,
        ]);
        PortalAccount::create([
            'branch_id' => $this->branch->id, 'portal_user_id' => $portalUser->id,
            'student_id' => $student->id, 'relation' => 'father', 'status' => true,
        ]);

        return $portalUser;
    }

    /**
     * Switch to a family login.
     *
     * `actingAs(..., 'portal')` alone is not enough once a test has already acted as staff: the
     * `web` guard stays authenticated, and `$request->user()` resolves the default guard first, so
     * `EnsurePortalScope` correctly refuses what looks like a staff request. A real browser only
     * ever holds one of the two, so this is a test artifact — but forgetting the guards is what
     * makes the test model reality.
     */
    private function actingAsGuardian(PortalUser $user): self
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'portal');
    }

    private function create(array $overrides = [])
    {
        return $this->actingAs($this->teacher)->postJson('/api/v1/assignments', array_merge([
            'class_config_id' => $this->mine->id,
            'subject_id' => $this->maths->id,
            'title' => 'Algebra exercises 1–10',
            'due_at' => now()->addWeek()->toDateTimeString(),
            'status' => 'published',
        ], $overrides));
    }

    public function test_a_teacher_can_publish_homework_for_a_subject_they_teach(): void
    {
        $this->create()->assertStatus(201)->assertJsonPath('data.title', 'Algebra exercises 1–10');

        $this->assertSame(1, Assignment::count());
        // Every enrolled student gets a pending row, so marking is a list to work down.
        $this->assertSame(1, AssignmentSubmission::count());
        $this->assertSame('pending', AssignmentSubmission::firstOrFail()->status);
    }

    public function test_a_teacher_cannot_set_homework_for_a_subject_they_do_not_teach(): void
    {
        $this->create(['subject_id' => $this->english->id])
            ->assertStatus(403)
            ->assertJsonPath('message', 'You can only set homework for subjects you are assigned to teach.');

        $this->assertSame(0, Assignment::count());
    }

    public function test_a_guardian_sees_published_homework_for_their_own_child_only(): void
    {
        $this->create()->assertStatus(201);

        $mine = $this->guardianFor($this->myStudent, 'g-mine');
        $rows = $this->actingAsGuardian($mine)->getJson('/api/v1/portal/assignments')
            ->assertStatus(200)->json('data');

        $this->assertCount(1, $rows);
        $this->assertSame('Algebra exercises 1–10', $rows[0]['title']);
        $this->assertSame('pending', $rows[0]['submission']['status']);

        // A guardian in the other section sees nothing — the assignment is not their class's.
        $theirs = $this->guardianFor($this->theirStudent, 'g-theirs');
        $this->assertSame([], $this->actingAsGuardian($theirs)->getJson('/api/v1/portal/assignments')
            ->assertStatus(200)->json('data'));
    }

    /** Draft work must not appear in the portal the night a teacher is preparing it. */
    public function test_draft_homework_is_invisible_to_families(): void
    {
        $this->create(['status' => 'draft'])->assertStatus(201);

        $guardian = $this->guardianFor($this->myStudent, 'g1');

        $this->assertSame([], $this->actingAsGuardian($guardian)->getJson('/api/v1/portal/assignments')
            ->assertStatus(200)->json('data'));
    }

    public function test_a_guardian_sees_only_their_own_child_s_marks(): void
    {
        $id = $this->create()->json('data.id');

        $this->actingAs($this->teacher)->postJson("/api/v1/assignments/{$id}/submissions", [
            'entries' => [[
                'student_id' => $this->myStudent->id,
                'status' => 'marked',
                'marks' => 8,
                'remarks' => 'Neat work.',
            ]],
        ])->assertStatus(200);

        $guardian = $this->guardianFor($this->myStudent, 'g1');
        $row = $this->actingAsGuardian($guardian)->getJson('/api/v1/portal/assignments')
            ->assertStatus(200)->json('data.0');

        $this->assertSame('marked', $row['submission']['status']);
        $this->assertSame('8.00', $row['submission']['marks']);
        $this->assertSame('Neat work.', $row['submission']['remarks']);

        // The payload carries one submission — this student's — never the class's.
        $this->assertArrayNotHasKey('submissions', $row);
    }

    public function test_marks_cannot_be_recorded_for_a_student_outside_the_class(): void
    {
        $id = $this->create()->json('data.id');

        $this->actingAs($this->teacher)->postJson("/api/v1/assignments/{$id}/submissions", [
            'entries' => [['student_id' => $this->theirStudent->id, 'status' => 'marked', 'marks' => 10]],
        ])->assertStatus(422);
    }

    /** Re-seeding must never wipe work a student has already handed in. */
    public function test_reseeding_submissions_preserves_what_is_already_recorded(): void
    {
        $id = $this->create()->json('data.id');

        $this->actingAs($this->teacher)->postJson("/api/v1/assignments/{$id}/submissions", [
            'entries' => [['student_id' => $this->myStudent->id, 'status' => 'submitted']],
        ])->assertStatus(200);

        // An edit that moves the class re-seeds; the same class must be a no-op for existing rows.
        $this->actingAs($this->teacher)->patchJson("/api/v1/assignments/{$id}", [
            'class_config_id' => $this->mine->id,
            'subject_id' => $this->maths->id,
            'title' => 'Algebra exercises 1–12',
            'due_at' => now()->addWeek()->toDateTimeString(),
        ])->assertStatus(200);

        $this->assertSame('submitted', AssignmentSubmission::where('student_id', $this->myStudent->id)->firstOrFail()->status);
    }
}
