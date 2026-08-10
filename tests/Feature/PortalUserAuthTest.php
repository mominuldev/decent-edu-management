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
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * One login endpoint, two populations.
 *
 * Staff are `users` rows signing in with an email; students and guardians are `portal_users` rows
 * signing in with a username, because most of them have no email address. The interesting property
 * is that neither can be reached from the other's credential, and that a failure looks the same
 * whichever table the identifier does or does not exist in.
 */
class PortalUserAuthTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Student $ana;

    protected function setUp(): void
    {
        parent::setUp();

        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);

        $this->ana = Student::create([
            'branch_id' => $this->branch->id, 'student_uid' => 'STU-ANA', 'name' => 'Ana',
            'sex' => 'female', 'fathers_name' => 'Father', 'mothers_name' => 'Mother', 'status' => 'active',
        ]);
    }

    private function makeLogin(array $attributes = []): PortalUser
    {
        $user = PortalUser::create([
            'organization_id' => $this->branch->organization_id,
            'branch_id' => $this->branch->id,
            'type' => 'guardian',
            'username' => '01712345678',
            'name' => 'Ana\'s Father',
            'password' => Hash::make('password'),
            'status' => true,
            ...$attributes,
        ]);

        PortalAccount::create([
            'branch_id' => $this->branch->id, 'portal_user_id' => $user->id,
            'student_id' => $this->ana->id, 'relation' => 'father', 'status' => true,
        ]);

        return $user;
    }

    private function makeStaff(): User
    {
        $staff = User::factory()->create([
            'organization_id' => $this->branch->organization_id,
            'email' => 'admin@test.local',
            'password' => Hash::make('password'),
        ]);
        $this->branch->users()->attach($staff->id, ['is_default' => true]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $staff->assignRole(Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']));

        return $staff;
    }

    public function test_a_guardian_signs_in_with_a_username_and_lands_in_the_portal(): void
    {
        $this->makeLogin();

        $data = $this->postJson('/api/v1/auth/login', ['login' => '01712345678', 'password' => 'password'])
            ->assertStatus(200)->json('data');

        $this->assertSame('guardian', $data['user']['type']);
        $this->assertSame('01712345678', $data['user']['username']);
        $this->assertSame([], $data['permissions'], 'A portal login holds no permissions at all.');
        $this->assertSame('Ana', $data['portal']['students'][0]['name']);
        $this->assertSame($this->branch->id, $data['active_branch']['id']);
    }

    /** The presence of `portal` is what routes the SPA; staff must never carry it. */
    public function test_staff_still_sign_in_with_their_email_and_get_no_portal_key(): void
    {
        $this->makeStaff();

        $data = $this->postJson('/api/v1/auth/login', ['email' => 'admin@test.local', 'password' => 'password'])
            ->assertStatus(200)->json('data');

        $this->assertNull($data['portal']);
        $this->assertSame('staff', $data['user']['type']);
    }

    public function test_a_student_signs_in_with_their_uid(): void
    {
        $pupil = PortalUser::create([
            'organization_id' => $this->branch->organization_id,
            'branch_id' => $this->branch->id,
            'type' => 'student',
            'username' => 'STU-ANA',
            'name' => 'Ana',
            'password' => Hash::make('password'),
            'status' => true,
        ]);
        PortalAccount::create([
            'branch_id' => $this->branch->id, 'portal_user_id' => $pupil->id,
            'student_id' => $this->ana->id, 'relation' => 'self', 'status' => true,
        ]);

        $data = $this->postJson('/api/v1/auth/login', ['login' => 'STU-ANA', 'password' => 'password'])
            ->assertStatus(200)->json('data');

        $this->assertSame('student', $data['user']['type']);
        $this->assertSame('self', $data['portal']['students'][0]['relation']);
    }

    /** A guardian who was given an email may type that instead of the username they were told. */
    public function test_a_guardian_may_also_sign_in_with_their_email(): void
    {
        $this->makeLogin(['email' => 'father@test.local']);

        $this->postJson('/api/v1/auth/login', ['login' => 'father@test.local', 'password' => 'password'])
            ->assertStatus(200)
            ->assertJsonPath('data.user.username', '01712345678');
    }

    public function test_a_disabled_portal_login_cannot_sign_in(): void
    {
        $this->makeLogin(['status' => false]);

        $this->postJson('/api/v1/auth/login', ['login' => '01712345678', 'password' => 'password'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('login');
    }

    /** Same message, same status, whether the identifier is unknown or the password is wrong. */
    public function test_a_wrong_password_and_an_unknown_username_fail_identically(): void
    {
        $this->makeLogin();

        $wrong = $this->postJson('/api/v1/auth/login', ['login' => '01712345678', 'password' => 'nope']);
        $unknown = $this->postJson('/api/v1/auth/login', ['login' => '01700000000', 'password' => 'nope']);

        $wrong->assertStatus(422);
        $unknown->assertStatus(422);
        $this->assertSame(
            $wrong->json('errors.login'),
            $unknown->json('errors.login'),
            'The failure must not reveal whether the account exists.',
        );
    }

    /** The mobile client gets the same two populations through the token transport. */
    public function test_a_guardian_can_take_a_bearer_token_and_read_the_portal(): void
    {
        $this->makeLogin();

        $token = $this->postJson('/api/v1/auth/token', [
            'login' => '01712345678', 'password' => 'password', 'device_name' => 'Handset',
        ])->assertStatus(201)->json('data.token');

        $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])
            ->getJson('/api/v1/portal/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.student.name', 'Ana');

        // …and that same token is refused everywhere staff live.
        $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])
            ->getJson('/api/v1/users')
            ->assertStatus(403);
    }

    /** Sessions are keyed on the staff guard's id, so a portal login must not be able to list any. */
    public function test_a_portal_login_cannot_list_sessions(): void
    {
        $user = $this->makeLogin();

        $this->actingAs($user, 'portal')->getJson('/api/v1/auth/sessions')->assertStatus(403);
    }

    public function test_a_portal_login_changes_its_own_password_against_its_own_guard(): void
    {
        $user = $this->makeLogin();

        $this->actingAs($user, 'portal')->postJson('/api/v1/auth/change-password', [
            'current_password' => 'password',
            'password' => 'N3wPassword!23',
            'password_confirmation' => 'N3wPassword!23',
        ])->assertStatus(200);

        $this->postJson('/api/v1/auth/login', ['login' => '01712345678', 'password' => 'N3wPassword!23'])
            ->assertStatus(200);
    }

    /** Two schools on one installation may each have a parent using the same phone number. */
    public function test_usernames_are_unique_per_organisation_not_globally(): void
    {
        $this->makeLogin();

        $otherOrg = Organization::create(['name' => 'Other Org', 'slug' => 'other-org']);
        $otherBranch = Branch::create(['organization_id' => $otherOrg->id, 'name' => 'Other', 'code' => 'OTH']);

        $twin = PortalUser::create([
            'organization_id' => $otherOrg->id,
            'branch_id' => $otherBranch->id,
            'type' => 'guardian',
            'username' => '01712345678',
            'name' => 'A different parent',
            'password' => Hash::make('password'),
            'status' => true,
        ]);

        $this->assertSame(2, PortalUser::where('username', '01712345678')->count());
        $this->assertNotSame($twin->organization_id, $this->branch->organization_id);
    }
}
