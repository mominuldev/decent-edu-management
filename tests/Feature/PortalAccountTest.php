<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\Portal\PortalAccount;
use App\Models\Portal\PortalUser;
use App\Models\Students\Student;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Office side of W9: issuing, reusing and revoking student and guardian logins. */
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

    private function issue(Student $student, array $overrides = []): array
    {
        return $this->postJson('/api/v1/portal-accounts', [
            'student_id' => $student->id,
            'name' => 'Parent',
            'email' => 'parent@test.local',
            'relation' => 'father',
            ...$overrides,
        ])->assertStatus(201)->json('data');
    }

    private function parent(): PortalUser
    {
        return PortalUser::where('email', 'parent@test.local')->firstOrFail();
    }

    public function test_issuing_a_login_returns_a_temporary_password_once(): void
    {
        $account = $this->issue($this->ana);

        $this->assertNotEmpty($account['temporary_password']);
        $this->assertSame('Ana', $account['student_name']);
        $this->assertSame('guardian', $account['type']);

        $this->assertTrue((bool) $this->parent()->must_reset_password);

        // The login is listed afterwards, but the password is not shown again.
        $listed = $this->getJson('/api/v1/portal-accounts')->assertStatus(200)->json('data.0');
        $this->assertArrayNotHasKey('temporary_password', $listed);
    }

    /** The point of the whole change: a family login is not a `users` row. */
    public function test_a_portal_login_is_not_a_staff_user(): void
    {
        $this->issue($this->ana);

        $this->assertSame(0, User::where('email', 'parent@test.local')->count());
        $this->assertSame(1, PortalUser::where('email', 'parent@test.local')->count());
    }

    /** No username given, so it is derived from something a parent can be told at the counter. */
    public function test_a_username_is_derived_when_none_is_given(): void
    {
        $guardian = $this->issue($this->ana, ['email' => null, 'phone' => '01712345678']);
        $this->assertSame('01712345678', $guardian['username']);

        $pupil = $this->issue($this->zara, ['email' => null, 'relation' => 'self', 'name' => 'Zara']);
        $this->assertSame('STU-ZARA', $pupil['username']);
        $this->assertSame('student', $pupil['type']);
    }

    /** Students and guardians are the same table, told apart by `type`. */
    public function test_students_and_guardians_share_one_table(): void
    {
        $this->issue($this->ana, ['email' => null, 'phone' => '01799999999']);
        $this->issue($this->ana, ['email' => null, 'relation' => 'self', 'name' => 'Ana']);

        $this->assertSame(
            ['guardian', 'student'],
            PortalUser::orderBy('type')->pluck('type')->all(),
        );
    }

    /** Siblings share one login rather than forcing a parent to remember two. */
    public function test_a_second_child_links_to_the_same_login(): void
    {
        $this->issue($this->ana);
        $second = $this->issue($this->zara);

        $this->assertNull($second['temporary_password']);
        $this->assertSame(1, PortalUser::where('email', 'parent@test.local')->count());
        $this->assertSame(2, PortalAccount::withoutBranchScope()->count());
    }

    public function test_an_existing_login_can_be_linked_to_another_child_explicitly(): void
    {
        $first = $this->issue($this->ana);

        $this->postJson('/api/v1/portal-accounts/link', [
            'portal_user_id' => $first['portal_user_id'],
            'student_id' => $this->zara->id,
            'relation' => 'father',
        ])->assertStatus(201);

        $this->assertSame(2, PortalAccount::withoutBranchScope()->count());
        $this->assertSame(1, PortalUser::count());
    }

    public function test_revoking_one_child_keeps_the_login_alive_for_the_other(): void
    {
        $first = $this->issue($this->ana);
        $this->issue($this->zara);

        $this->deleteJson('/api/v1/portal-accounts/'.$first['id'])->assertStatus(200);

        $this->assertSame(1, PortalAccount::withoutBranchScope()->count());
        $this->assertTrue((bool) $this->parent()->status, 'The login still has a child to see.');
    }

    public function test_revoking_the_last_child_deactivates_the_login(): void
    {
        $only = $this->issue($this->ana);

        $this->deleteJson('/api/v1/portal-accounts/'.$only['id'])->assertStatus(200);

        $this->assertFalse((bool) $this->parent()->status);
    }

    public function test_a_password_reset_issues_a_new_temporary_password(): void
    {
        $account = $this->issue($this->ana);
        $before = $this->parent()->password;

        $reset = $this->postJson('/api/v1/portal-accounts/'.$account['id'].'/reset-password')
            ->assertStatus(200)->json('data');

        $this->assertNotEmpty($reset['temporary_password']);
        $this->assertNotSame($before, $this->parent()->password);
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
