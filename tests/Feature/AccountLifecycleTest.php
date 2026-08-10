<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Release gate for W2: a disabled account, or a disabled branch, stops working on the next
 * request — not at the next login, which is the one a departed member of staff never performs.
 */
class AccountLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $this->org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);
    }

    private function makeStaff(bool $status = true, array $permissions = ['students.manage']): User
    {
        $user = User::create([
            'organization_id' => $this->org->id,
            'name' => 'Staff Member',
            'email' => 'staff'.uniqid().'@example.com',
            'password' => 'password',
            'status' => $status,
        ]);
        $this->branch->users()->attach($user->id, ['is_default' => true]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $role = Role::firstOrCreate(['name' => 'Staff', 'guard_name' => 'web']);
        foreach ($permissions as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $role->syncPermissions($permissions);
        $user->assignRole($role);

        return $user;
    }

    public function test_a_disabled_account_is_refused_on_an_ungated_route(): void
    {
        $user = $this->makeStaff(status: false);

        $this->actingAs($user)->getJson('/api/v1/auth/me')->assertStatus(403);
    }

    /**
     * The check has to live on the whole authenticated group, not on `staff` — which guards seven
     * routes. `students` carries a permission gate and no staff gate, so a check placed there
     * would have left the larger half of the API open to a deactivated account.
     */
    public function test_a_disabled_account_is_refused_on_a_permission_gated_route(): void
    {
        $user = $this->makeStaff(status: false);

        $this->actingAs($user)->getJson('/api/v1/students')->assertStatus(403);
    }

    public function test_a_bearer_token_stops_working_once_the_account_is_disabled(): void
    {
        $user = $this->makeStaff();
        $token = $user->createToken('phone')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me')->assertStatus(200);

        $user->forceFill(['status' => false])->save();

        // The test client keeps one application instance across requests, so the guard still holds
        // the user it resolved a moment ago. A real second request is a new process; drop the
        // cached guard so this asserts what production does.
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me')->assertStatus(403);
    }

    public function test_deactivating_a_user_revokes_their_tokens(): void
    {
        $admin = $this->actingAsSuperAdmin($this->branch);
        $admin->forceFill(['organization_id' => $this->org->id])->save();

        $victim = $this->makeStaff();
        $victim->createToken('phone');
        $this->assertSame(1, $victim->tokens()->count());

        $this->actingAs($admin)
            ->postJson("/api/v1/users/{$victim->id}/deactivate")
            ->assertStatus(200);

        $this->assertSame(0, $victim->fresh()->tokens()->count(), 'Deactivation must revoke tokens.');
        $this->assertFalse((bool) $victim->fresh()->status);
    }

    public function test_a_disabled_branch_is_no_longer_a_default_branch(): void
    {
        $user = $this->makeStaff();

        $this->assertTrue($user->canAccessBranch($this->branch->id));
        $this->assertNotNull($user->defaultBranch());

        $this->branch->forceFill(['status' => false])->save();
        $user->unsetRelation('branches');

        // The two used to disagree: canAccessBranch said no while defaultBranch handed the very
        // same branch back to EnsureBranchContext, which then made it active.
        $this->assertFalse($user->canAccessBranch($this->branch->id));
        $this->assertNull($user->defaultBranch(), 'A disabled branch must not resolve as a default.');
    }

    public function test_creating_a_user_never_puts_a_credential_in_the_message(): void
    {
        $admin = $this->actingAsSuperAdmin($this->branch);
        $admin->forceFill(['organization_id' => $this->org->id])->save();
        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);

        $response = $this->actingAs($admin)->postJson('/api/v1/users', [
            'name' => 'New Person',
            'email' => 'new.person@example.com',
            'branch_ids' => [$this->branch->id],
            'role' => 'Admin',
            'send_invitation' => false,
        ])->assertStatus(201);

        $password = $response->json('data.temporary_password');

        $this->assertNotEmpty($password, 'Offline handover still returns the password in data.');
        $this->assertStringNotContainsString(
            $password,
            $response->json('message'),
            'The message field reaches logs, toasts and Sentry — it must never carry the credential.',
        );
    }
}
