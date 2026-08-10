<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Fees\FeeCollection;
use App\Models\Hr\Designation;
use App\Models\Hr\Employee;
use App\Models\Organization;
use App\Models\Students\Student;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * W11 release gate: one box finds students, employees and receipts — and shows each caller only
 * the types they may read.
 */
class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $this->org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);

        $student = Student::create([
            'branch_id' => $this->branch->id, 'student_uid' => 'STU-7', 'name' => 'Rahim Uddin',
            'sex' => 'male', 'fathers_name' => 'F', 'mothers_name' => 'M', 'status' => 'active',
        ]);

        $designation = Designation::create(['branch_id' => $this->branch->id, 'name' => 'Assistant Teacher']);
        Employee::create([
            'branch_id' => $this->branch->id, 'employee_uid' => 'T-9', 'name' => 'Rahim Mia',
            'employee_type' => 'teacher', 'designation_id' => $designation->id,
            'sex' => 'male', 'joining_date' => '2024-01-01',
        ]);

        FeeCollection::create([
            'branch_id' => $this->branch->id, 'student_id' => $student->id, 'receipt_no' => 'RCPT-000042',
            'collected_at' => now(), 'total_amount' => 500, 'payment_method' => 'cash',
        ]);
    }

    private function userWith(array $permissions): User
    {
        $user = User::create([
            'organization_id' => $this->org->id, 'name' => 'Someone',
            'email' => 'someone'.uniqid().'@example.com', 'password' => 'password', 'status' => true,
        ]);
        $this->branch->users()->attach($user->id, ['is_default' => true]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $role = Role::firstOrCreate(['name' => 'R'.uniqid(), 'guard_name' => 'web']);
        foreach ($permissions as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $role->syncPermissions($permissions);
        $user->assignRole($role);

        return $user;
    }

    private function search(User $user, string $q): array
    {
        return $this->actingAs($user)->getJson('/api/v1/search?q='.urlencode($q))
            ->assertStatus(200)->json('data');
    }

    public function test_one_term_reaches_every_type_the_caller_can_read(): void
    {
        $admin = $this->userWith(['students.manage', 'hr.manage', 'fees.manage']);

        $types = collect($this->search($admin, 'Rahim'))->pluck('type')->unique()->sort()->values()->all();

        // The receipt is matched through the payer's name, which is how the request arrives at a
        // counter — "find Rahim's receipt", not "find RCPT-000042".
        $this->assertSame(['receipt', 'student', 'teacher'], $types);
    }

    public function test_an_accountant_finds_the_receipt_and_not_the_personnel_record(): void
    {
        $accountant = $this->userWith(['fees.manage']);

        $results = collect($this->search($accountant, 'Rahim'));

        $this->assertSame(['receipt'], $results->pluck('type')->unique()->values()->all());
        $this->assertSame('RCPT-000042', $results->first()['title']);
    }

    public function test_a_receipt_can_be_found_by_its_number(): void
    {
        $accountant = $this->userWith(['fees.manage']);

        $this->assertSame('RCPT-000042', collect($this->search($accountant, '000042'))->first()['title']);
    }

    public function test_results_carry_a_link_that_opens_the_record(): void
    {
        $admin = $this->userWith(['students.manage']);
        $student = Student::firstOrFail();

        $this->assertSame("/students/{$student->id}/edit", collect($this->search($admin, 'Rahim'))->first()['url']);
    }

    /** A single character matches most of a school; it helps nobody and costs three LIKE scans. */
    public function test_a_one_character_query_returns_nothing(): void
    {
        $admin = $this->userWith(['students.manage']);

        $this->assertSame([], $this->search($admin, 'R'));
    }

    public function test_another_branch_is_never_searched(): void
    {
        $other = Branch::create(['organization_id' => $this->org->id, 'name' => 'Second', 'code' => 'SEC']);
        $user = User::create([
            'organization_id' => $this->org->id, 'name' => 'Other Branch',
            'email' => 'other@example.com', 'password' => 'password', 'status' => true,
        ]);
        $other->users()->attach($user->id, ['is_default' => true]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($other->id);
        $role = Role::firstOrCreate(['name' => 'OtherRole', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'students.manage', 'guard_name' => 'web']);
        $role->syncPermissions(['students.manage']);
        $user->assignRole($role);

        $this->assertSame([], $this->search($user, 'Rahim'));
    }

    public function test_a_portal_login_cannot_search_at_all(): void
    {
        $this->getJson('/api/v1/search?q=Rahim')->assertStatus(401);
    }
}
