<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\Portal\PortalAccount;
use App\Models\Students\Student;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Office side of W9: issuing, reusing and revoking guardian logins. */
class PortalAccountTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Student $ana;

    private Student $zara;

    protected function setUp(): void
    {
        parent::setUp();

        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);

        Permission::firstOrCreate(['name' => 'portal.access', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Guardian', 'guard_name' => 'web'])->syncPermissions(['portal.access']);

        $this->ana = $this->makeStudent('STU-ANA', 'Ana');
        $this->zara = $this->makeStudent('STU-ZARA', 'Zara');

        $this->actingAsSuperAdmin($this->branch);
    }

    private function makeStudent(string $uid, string $name): Student
    {
        return Student::create([
            'branch_id' => $this->branch->id, 'student_uid' => $uid, 'name' => $name,
            'sex' => 'female', 'fathers_name' => 'Father', 'mothers_name' => 'Mother', 'status' => 'active',
        ]);
    }

    private function issue(Student $student, string $email = 'parent@test.local'): array
    {
        return $this->postJson('/api/v1/portal-accounts', [
            'student_id' => $student->id,
            'name' => 'Parent',
            'email' => $email,
            'relation' => 'father',
        ])->assertStatus(201)->json('data');
    }

    public function test_issuing_a_login_returns_a_temporary_password_once(): void
    {
        $account = $this->issue($this->ana);

        $this->assertNotEmpty($account['temporary_password']);
        $this->assertSame('Ana', $account['student_name']);

        $user = User::where('email', 'parent@test.local')->firstOrFail();
        $this->assertTrue((bool) $user->must_reset_password);

        // The login is listed afterwards, but the password is not shown again.
        $listed = $this->getJson('/api/v1/portal-accounts')->assertStatus(200)->json('data.0');
        $this->assertArrayNotHasKey('temporary_password', $listed);
    }

    /** Siblings share one login rather than forcing a parent to remember two. */
    public function test_a_second_child_links_to_the_same_login(): void
    {
        $this->issue($this->ana);
        $second = $this->issue($this->zara);

        $this->assertNull($second['temporary_password']);
        $this->assertSame(1, User::where('email', 'parent@test.local')->count());
        $this->assertSame(2, PortalAccount::withoutBranchScope()->count());
    }

    public function test_a_portal_login_holds_only_portal_access(): void
    {
        $this->issue($this->ana);

        $user = User::where('email', 'parent@test.local')->firstOrFail();

        $this->assertSame(['portal.access'], $user->getAllPermissions()->pluck('name')->all());
        $this->assertSame(['Guardian'], $user->getRoleNames()->all());
    }

    public function test_revoking_one_child_keeps_the_login_alive_for_the_other(): void
    {
        $first = $this->issue($this->ana);
        $this->issue($this->zara);

        $this->deleteJson('/api/v1/portal-accounts/'.$first['id'])->assertStatus(200);

        $user = User::where('email', 'parent@test.local')->firstOrFail();
        $this->assertSame(1, PortalAccount::withoutBranchScope()->count());
        $this->assertTrue((bool) $user->fresh()->status, 'The login still has a child to see.');
    }

    public function test_revoking_the_last_child_deactivates_the_login(): void
    {
        $only = $this->issue($this->ana);

        $this->deleteJson('/api/v1/portal-accounts/'.$only['id'])->assertStatus(200);

        $this->assertFalse((bool) User::where('email', 'parent@test.local')->firstOrFail()->status);
    }

    public function test_a_password_reset_issues_a_new_temporary_password(): void
    {
        $account = $this->issue($this->ana);
        $before = User::where('email', 'parent@test.local')->value('password');

        $reset = $this->postJson('/api/v1/portal-accounts/'.$account['id'].'/reset-password')
            ->assertStatus(200)->json('data');

        $this->assertNotEmpty($reset['temporary_password']);
        $this->assertNotSame($before, User::where('email', 'parent@test.local')->value('password'));
    }

    public function test_a_student_from_another_branch_cannot_be_linked(): void
    {
        $otherBranch = Branch::create([
            'organization_id' => $this->branch->organization_id, 'name' => 'Second', 'code' => 'SEC',
        ]);
        $foreign = Student::withoutBranchScope()->create([
            'branch_id' => $otherBranch->id, 'student_uid' => 'STU-X', 'name' => 'Foreign',
            'sex' => 'male', 'fathers_name' => 'F', 'mothers_name' => 'M', 'status' => 'active',
        ]);

        $this->postJson('/api/v1/portal-accounts', [
            'student_id' => $foreign->id, 'name' => 'Parent', 'email' => 'x@test.local', 'relation' => 'father',
        ])->assertStatus(422);
    }
}
