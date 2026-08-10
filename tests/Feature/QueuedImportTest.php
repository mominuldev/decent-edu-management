<?php

namespace Tests\Feature;

use App\Jobs\ProcessImportBatch;
use App\Models\Academic\AcademicYear;
use App\Models\Academic\ClassConfig;
use App\Models\Academic\SchoolClass;
use App\Models\Academic\Section;
use App\Models\Academic\Shift;
use App\Models\Branch;
use App\Models\Imports\ImportBatch;
use App\Models\Organization;
use App\Models\Students\Student;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * W13 release gate: a bulk import is queued, reports its progress, and hands back a per-row error
 * report — instead of being capped at 100 rows inside the request.
 */
class QueuedImportTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private ClassConfig $classConfig;

    private AcademicYear $year;

    protected function setUp(): void
    {
        parent::setUp();

        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);

        $class = SchoolClass::create(['branch_id' => $this->branch->id, 'name' => 'Six']);
        $shift = Shift::create(['branch_id' => $this->branch->id, 'name' => 'Morning']);
        $section = Section::create(['branch_id' => $this->branch->id, 'name' => 'A']);
        $this->classConfig = ClassConfig::create([
            'branch_id' => $this->branch->id, 'class_id' => $class->id,
            'shift_id' => $shift->id, 'section_id' => $section->id,
        ]);
        $this->year = AcademicYear::create(['branch_id' => $this->branch->id, 'name' => '2026', 'is_current' => true]);

        $this->actingAsSuperAdmin($this->branch);
    }

    /** @return array<int, array<string, string>> */
    private function students(int $count, int $from = 1): array
    {
        return collect(range($from, $from + $count - 1))->map(fn (int $i) => [
            'student_uid' => "STU-{$i}",
            'name' => "Student {$i}",
            'sex' => 'male',
            'fathers_name' => 'F',
            'mothers_name' => 'M',
            'roll' => (string) $i,
        ])->all();
    }

    private function bulkRegister(array $students)
    {
        return $this->postJson('/api/v1/students/bulk-register', [
            'academic_year_id' => $this->year->id,
            'class_config_id' => $this->classConfig->id,
            'students' => $students,
        ]);
    }

    public function test_a_bulk_register_is_queued_rather_than_run_in_the_request(): void
    {
        Queue::fake();

        $response = $this->bulkRegister($this->students(3))->assertStatus(202);

        Queue::assertPushed(ProcessImportBatch::class);

        // Queued, so nothing has been written yet and the payload says so honestly.
        $response->assertJsonPath('data.status', 'queued');
        $response->assertJsonPath('data.total_rows', 3);
        $this->assertSame(0, Student::count());
    }

    public function test_far_more_than_the_old_hundred_row_cap_is_accepted(): void
    {
        // The old limit was 100 per upload, so a school onboarding 1,200 students needed twelve.
        $response = $this->bulkRegister($this->students(250))->assertStatus(202);

        $response->assertJsonPath('data.summary.created_count', 250);
        $this->assertSame(250, Student::count());
    }

    public function test_progress_and_the_outcome_can_be_polled(): void
    {
        $batchId = $this->bulkRegister($this->students(5))->json('data.id');

        $this->getJson("/api/v1/imports/{$batchId}")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.processed_rows', 5)
            ->assertJsonPath('data.summary.created_count', 5);
    }

    public function test_bad_rows_are_reported_without_costing_the_good_ones(): void
    {
        $rows = $this->students(2);
        // Duplicate uid — the second copy collides on (branch_id, student_uid).
        $rows[] = $rows[0];

        $batchId = $this->bulkRegister($rows)->json('data.id');

        $this->getJson("/api/v1/imports/{$batchId}")
            ->assertStatus(200)
            ->assertJsonPath('data.summary.created_count', 2)
            ->assertJsonPath('data.summary.failed_count', 1);

        $csv = $this->get("/api/v1/imports/{$batchId}/errors")->assertStatus(200)->streamedContent();

        $this->assertStringContainsString('line,identifier,errors', $csv);
        $this->assertStringContainsString('STU-1', $csv);
    }

    /** The rows are personal data and are consumed by the job; they should not linger. */
    public function test_the_row_payload_is_discarded_once_the_import_finishes(): void
    {
        $batchId = $this->bulkRegister($this->students(2))->json('data.id');

        $this->assertNull(ImportBatch::findOrFail($batchId)->rows);
    }

    public function test_another_branch_cannot_read_this_batch(): void
    {
        $batchId = $this->bulkRegister($this->students(1))->json('data.id');

        $other = Branch::create([
            'organization_id' => $this->branch->organization_id, 'name' => 'Second', 'code' => 'SEC',
        ]);
        $this->actingAsSuperAdmin($other);

        $this->getJson("/api/v1/imports/{$batchId}")->assertStatus(404);
    }
}
