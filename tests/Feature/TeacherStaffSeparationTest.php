<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Hr\Designation;
use App\Models\Hr\Employee;
use App\Models\Organization;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Teachers and Staff are two resources over one `employees` table, split by employee_type.
 * These cover the separation holding in both directions, plus the bulk import.
 */
class TeacherStaffSeparationTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Designation $designation;

    protected function setUp(): void
    {
        parent::setUp();
        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);

        $this->designation = Designation::create([
            'branch_id' => $this->branch->id, 'name' => 'Assistant Teacher', 'serial' => 3,
        ]);

        $this->actingAsSuperAdmin($this->branch);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'employee_uid' => 'E-001',
            'name' => 'Abdul Karim',
            'designation_id' => $this->designation->id,
            'sex' => 'male',
            'joining_date' => '2024-01-01',
        ], $overrides);
    }

    public function test_a_teacher_is_created_as_a_teacher_and_appears_only_in_the_teacher_list(): void
    {
        $this->postJson('/api/v1/hr/teachers', $this->payload([
            'education' => 'M.Sc in Physics',
            'is_department_head' => true,
            'monthly_salary' => 42000,
        ]))->assertStatus(201)
            ->assertJsonPath('data.employee_type', 'teacher')
            ->assertJsonPath('data.education', 'M.Sc in Physics')
            ->assertJsonPath('data.is_department_head', true);

        $this->getJson('/api/v1/hr/teachers')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/hr/staff')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_staff_member_is_created_as_staff_and_appears_only_in_the_staff_list(): void
    {
        $this->postJson('/api/v1/hr/staff', $this->payload(['employee_uid' => 'S-001', 'name' => 'Nasir']))
            ->assertStatus(201)
            ->assertJsonPath('data.employee_type', 'staff');

        $this->getJson('/api/v1/hr/staff')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/hr/teachers')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_teacher_with_no_subjects_assigned_still_shows_up(): void
    {
        // The old scope derived "teacher" from having subject_teacher rows, so a newly hired
        // teacher was invisible until someone timetabled them.
        $this->postJson('/api/v1/hr/teachers', $this->payload())->assertStatus(201);

        $this->getJson('/api/v1/hr/teachers')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Abdul Karim');
    }

    public function test_staff_endpoints_refuse_to_operate_on_a_teacher(): void
    {
        $id = $this->postJson('/api/v1/hr/teachers', $this->payload())->json('data.id');

        $this->getJson("/api/v1/hr/staff/{$id}")->assertNotFound();
        $this->putJson("/api/v1/hr/staff/{$id}", ['name' => 'Renamed'])->assertNotFound();
        $this->deleteJson("/api/v1/hr/staff/{$id}")->assertNotFound();

        $this->assertSame('Abdul Karim', Employee::find($id)->name);
    }

    public function test_teacher_endpoints_refuse_to_operate_on_a_staff_member(): void
    {
        $id = $this->postJson('/api/v1/hr/staff', $this->payload(['employee_uid' => 'S-002']))->json('data.id');

        $this->getJson("/api/v1/hr/teachers/{$id}")->assertNotFound();
        $this->deleteJson("/api/v1/hr/teachers/{$id}")->assertNotFound();
    }

    public function test_staff_creation_ignores_teacher_only_fields(): void
    {
        $this->postJson('/api/v1/hr/staff', $this->payload([
            'employee_uid' => 'S-003',
            'education' => 'Should not stick',
            'is_department_head' => true,
        ]))->assertStatus(201)
            ->assertJsonPath('data.education', null)
            ->assertJsonPath('data.is_department_head', false);
    }

    public function test_duplicate_uid_within_a_branch_is_rejected(): void
    {
        $this->postJson('/api/v1/hr/teachers', $this->payload())->assertStatus(201);

        $this->postJson('/api/v1/hr/staff', $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('employee_uid');
    }

    // ---- Bulk import ------------------------------------------------------------------

    private function csv(string $body): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('teachers.csv', $body);
    }

    private function header(): string
    {
        return "employee_uid,name,designation,sex,joining_date,monthly_salary\n";
    }

    public function test_import_creates_rows_and_matches_designation_by_name(): void
    {
        $file = $this->csv($this->header()
            ."T-100,Rahim Uddin,Assistant Teacher,male,2024-01-01,30000\n"
            ."T-101,Karim Mia,assistant teacher,male,2024-02-01,31000\n");

        $this->post('/api/v1/hr/teachers/import', ['file' => $file])
            ->assertStatus(202)
            ->assertJsonPath('data.summary.created_count', 2)
            ->assertJsonPath('data.summary.failed_count', 0);

        $this->assertSame(2, Employee::teachers()->count());
        // Case-insensitive designation match.
        $this->assertSame($this->designation->id, Employee::where('employee_uid', 'T-101')->first()->designation_id);
    }

    public function test_import_reports_bad_rows_by_line_and_still_imports_the_good_ones(): void
    {
        $file = $this->csv($this->header()
            ."T-200,Good Row,Assistant Teacher,male,2024-01-01,30000\n"
            .",Missing Uid,Assistant Teacher,male,2024-01-01,30000\n"
            ."T-202,Unknown Designation,Head Chef,male,2024-01-01,30000\n");

        $response = $this->post('/api/v1/hr/teachers/import', ['file' => $file])->assertStatus(202);

        $response->assertJsonPath('data.summary.created_count', 1)
            ->assertJsonPath('data.summary.failed_count', 2);

        $failed = collect($response->json('data.failed'));
        $this->assertSame([3, 4], $failed->pluck('line')->all());
        $this->assertStringContainsString('Head Chef', implode(' ', $failed->last()['errors']));
    }

    public function test_import_rejects_a_uid_duplicated_inside_the_same_file(): void
    {
        $file = $this->csv($this->header()
            ."T-300,First,Assistant Teacher,male,2024-01-01,30000\n"
            ."T-300,Second,Assistant Teacher,male,2024-01-01,30000\n");

        $response = $this->post('/api/v1/hr/teachers/import', ['file' => $file])->assertStatus(202);

        $response->assertJsonPath('data.summary.created_count', 1)
            ->assertJsonPath('data.summary.failed_count', 1);
        $this->assertStringContainsString('line 2', implode(' ', $response->json('data.failed.0.errors')));
    }

    public function test_import_rejects_a_file_missing_required_columns(): void
    {
        $file = $this->csv("name,sex\nRahim,male\n");

        $this->post('/api/v1/hr/teachers/import', ['file' => $file])
            ->assertStatus(422);
    }

    public function test_import_into_staff_creates_staff_not_teachers(): void
    {
        $file = $this->csv($this->header()."S-400,Office Person,Assistant Teacher,male,2024-01-01,20000\n");

        $this->post('/api/v1/hr/staff/import', ['file' => $file])
            ->assertStatus(202)
            ->assertJsonPath('data.summary.created_count', 1);

        $this->assertSame(1, Employee::staff()->count());
        $this->assertSame(0, Employee::teachers()->count());
    }

    public function test_sample_download_lists_the_expected_headers(): void
    {
        $response = $this->get('/api/v1/hr/teachers/import/sample')->assertOk();

        $this->assertStringContainsString('employee_uid,name', $response->streamedContent());
    }
}
