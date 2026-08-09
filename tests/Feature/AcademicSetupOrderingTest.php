<?php

namespace Tests\Feature;

use App\Models\Academic\SchoolClass;
use App\Models\Academic\Subject;
use App\Models\Branch;
use App\Models\Organization;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Covers the two Phase-1 additions to the generic academic setup surface: persisting a
 * display order (which drives the promotion ladder) and the subject `type` classification.
 */
class AcademicSetupOrderingTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $org = Organization::create(['name' => 'Test Org', 'slug' => 'test-org']);
        $this->branch = Branch::create(['organization_id' => $org->id, 'name' => 'Main Branch', 'code' => 'MAIN']);
        app(BranchContext::class)->set($this->branch->id);
        $this->actingAsSuperAdmin($this->branch);
    }

    private function classes(): array
    {
        return collect(['Six', 'Seven', 'Eight'])
            ->map(fn (string $name, int $i) => SchoolClass::create([
                'branch_id' => $this->branch->id, 'name' => $name, 'serial' => $i,
            ]))
            ->all();
    }

    public function test_reorder_rewrites_serial_as_the_submitted_position(): void
    {
        [$six, $seven, $eight] = $this->classes();

        $this->patchJson('/api/v1/academic/classes/reorder', [
            'ids' => [$eight->id, $six->id, $seven->id],
        ])->assertOk();

        $this->assertSame(0, $eight->fresh()->serial);
        $this->assertSame(1, $six->fresh()->serial);
        $this->assertSame(2, $seven->fresh()->serial);
    }

    public function test_reorder_normalises_gaps_left_by_manual_serial_edits(): void
    {
        $a = SchoolClass::create(['branch_id' => $this->branch->id, 'name' => 'Nine', 'serial' => 40]);
        $b = SchoolClass::create(['branch_id' => $this->branch->id, 'name' => 'Ten', 'serial' => 40]);

        $this->patchJson('/api/v1/academic/classes/reorder', ['ids' => [$a->id, $b->id]])->assertOk();

        $this->assertSame(0, $a->fresh()->serial);
        $this->assertSame(1, $b->fresh()->serial);
    }

    public function test_reorder_rejects_ids_from_another_branch(): void
    {
        $other = Branch::create([
            'organization_id' => $this->branch->organization_id, 'name' => 'Second', 'code' => 'SEC',
        ]);
        // forceCreate, not create: branch_id isn't fillable, so a mass-assigned value is
        // dropped and the BelongsToBranch creating hook would stamp the *active* branch instead.
        $foreign = SchoolClass::withoutGlobalScope('branch')->forceCreate([
            'branch_id' => $other->id, 'name' => 'Outsider',
        ]);
        [$six] = $this->classes();

        $this->patchJson('/api/v1/academic/classes/reorder', ['ids' => [$six->id, $foreign->id]])
            ->assertStatus(422);

        // The valid half of the payload must not have been written either.
        $this->assertSame(0, $six->fresh()->serial);
    }

    public function test_reorder_requires_a_non_empty_id_list(): void
    {
        $this->patchJson('/api/v1/academic/classes/reorder', ['ids' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors('ids');
    }

    public function test_subject_type_defaults_to_core_and_round_trips(): void
    {
        $created = $this->postJson('/api/v1/academic/subjects', [
            'name' => 'Bangla', 'code' => 'BAN',
        ])->assertStatus(201)->json('data');

        $this->assertSame('core', $created['type']);

        $this->putJson("/api/v1/academic/subjects/{$created['id']}", [
            'name' => 'Bangla', 'code' => 'BAN', 'type' => 'optional',
        ])->assertOk()->assertJsonPath('data.type', 'optional');

        $this->assertSame('optional', Subject::find($created['id'])->type);
    }

    public function test_subject_type_rejects_an_unknown_value(): void
    {
        $this->postJson('/api/v1/academic/subjects', [
            'name' => 'Physics', 'type' => 'elective',
        ])->assertStatus(422)->assertJsonValidationErrors('type');
    }
}
