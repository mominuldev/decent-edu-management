<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\Portal\PortalUser;
use App\Models\Students\Student;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * The data half of the portal_users migration, which a fresh test database would otherwise never
 * run: on an empty portal_accounts table there is nothing to move, so the branch that matters most
 * to a live installation is exactly the branch the suite skips.
 *
 * So the old shape is rebuilt here deliberately — a guardian login as a `users` row carrying the
 * Guardian role, and a portal_accounts row keyed on `user_id` — and the migration is run against it.
 */
class PortalUserMigrationTest extends TestCase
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

    /** Puts the schema back the way it was before this change, and returns the legacy login. */
    private function revertToTheOldShape(): User
    {
        Schema::drop('portal_accounts');
        Schema::dropIfExists('portal_users');

        Schema::create('portal_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->enum('relation', ['self', 'father', 'mother', 'guardian'])->default('guardian');
            $table->boolean('status')->default(true);
            $table->dateTime('last_login_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Permission::firstOrCreate(['name' => 'portal.access', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'Guardian', 'guard_name' => 'web']);
        $role->syncPermissions(['portal.access']);

        $legacy = User::factory()->create([
            'organization_id' => $this->branch->organization_id,
            'name' => "Ana's father",
            'email' => 'legacy-parent@test.local',
            'phone' => '01712345678',
            'password' => Hash::make('their-old-password'),
            'status' => true,
        ]);

        $this->branch->users()->attach($legacy->id, ['is_default' => true]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $legacy->assignRole($role);

        DB::table('portal_accounts')->insert([
            'branch_id' => $this->branch->id,
            'user_id' => $legacy->id,
            'student_id' => $this->ana->id,
            'relation' => 'father',
            'status' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $legacy;
    }

    private function runMigration(): void
    {
        (require base_path('database/migrations/2026_08_10_100000_create_portal_users_table.php'))->up();
    }

    public function test_an_existing_guardian_login_moves_into_the_new_table(): void
    {
        $legacy = $this->revertToTheOldShape();
        $oldHash = $legacy->password;

        $this->runMigration();

        $moved = PortalUser::firstOrFail();

        $this->assertSame('guardian', $moved->type);
        // Their email was the identifier they signed in with, so it stays one.
        $this->assertSame('legacy-parent@test.local', $moved->username);
        $this->assertSame('legacy-parent@test.local', $moved->email);
        $this->assertSame("Ana's father", $moved->name);
        $this->assertSame('01712345678', $moved->phone);
        $this->assertSame($this->branch->id, $moved->branch_id);
        $this->assertSame($this->branch->organization_id, $moved->organization_id);

        // The password comes across untouched: nobody has to be re-issued a credential.
        $this->assertSame($oldHash, $moved->password);
        $this->assertTrue(Hash::check('their-old-password', $moved->password));
    }

    public function test_the_link_to_the_child_survives_the_move(): void
    {
        $this->revertToTheOldShape();

        $this->runMigration();

        $moved = PortalUser::firstOrFail();
        $account = DB::table('portal_accounts')->first();

        $this->assertSame($moved->id, $account->portal_user_id);
        $this->assertSame($this->ana->id, $account->student_id);
        $this->assertSame('father', $account->relation);
        $this->assertSame($this->branch->id, $account->branch_id);
    }

    /**
     * The old `users` row is deactivated rather than deleted — one of them may belong to a teacher
     * whose own child attends, and deleting that would take their staff account with it.
     */
    public function test_the_old_users_row_is_closed_but_not_deleted(): void
    {
        $legacy = $this->revertToTheOldShape();

        $this->runMigration();

        $stale = User::find($legacy->id);

        $this->assertNotNull($stale, 'The row is kept; only its access is withdrawn.');
        $this->assertFalse((bool) $stale->status);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $this->assertSame([], $stale->fresh()->getRoleNames()->all());
    }

    /** After the move, the credential they already had signs them into the portal. */
    public function test_a_migrated_login_can_still_sign_in(): void
    {
        $this->revertToTheOldShape();

        $this->runMigration();

        $this->postJson('/api/v1/auth/login', [
            'login' => 'legacy-parent@test.local',
            'password' => 'their-old-password',
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.user.type', 'guardian')
            ->assertJsonPath('data.portal.students.0.name', 'Ana');
    }
}
