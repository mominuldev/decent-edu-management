<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\Students\Student;
use App\Rules\ExistsInBranch;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * W14: the "exists, in *this* branch" rule that replaces a hand-written
 * `Rule::exists(...)->where('branch_id', $branchId)` at dozens of call sites.
 *
 * The property that matters is the last one: it fails closed. A validation rule that passed while
 * unscoped would be a way past the tenancy boundary, so it matches the posture of the
 * `BelongsToBranch` global scope rather than trusting that a branch is always set.
 */
class ExistsInBranchRuleTest extends TestCase
{
    use RefreshDatabase;

    private Branch $a;

    private Branch $b;

    private Student $inA;

    protected function setUp(): void
    {
        parent::setUp();

        $org = Organization::create(['name' => 'O', 'slug' => 'o']);
        $this->a = Branch::create(['organization_id' => $org->id, 'name' => 'A', 'code' => 'A']);
        $this->b = Branch::create(['organization_id' => $org->id, 'name' => 'B', 'code' => 'B']);

        app(BranchContext::class)->set($this->a->id);
        $this->inA = Student::create([
            'branch_id' => $this->a->id, 'student_uid' => 'S-1', 'name' => 'Student A',
            'sex' => 'male', 'fathers_name' => 'F', 'mothers_name' => 'M', 'status' => 'active',
        ]);
    }

    private function passes(mixed $value): bool
    {
        return Validator::make(
            ['student_id' => $value],
            ['student_id' => [new ExistsInBranch('students')]],
        )->passes();
    }

    public function test_a_row_in_the_active_branch_passes(): void
    {
        app(BranchContext::class)->set($this->a->id);

        $this->assertTrue($this->passes($this->inA->id));
    }

    public function test_the_same_row_fails_from_another_branch(): void
    {
        app(BranchContext::class)->set($this->b->id);

        $this->assertFalse($this->passes($this->inA->id));
    }

    public function test_an_id_that_does_not_exist_at_all_fails(): void
    {
        app(BranchContext::class)->set($this->a->id);

        $this->assertFalse($this->passes(99999));
    }

    /** Soft-deleted rows are gone as far as a picker is concerned. */
    public function test_a_soft_deleted_row_fails(): void
    {
        app(BranchContext::class)->set($this->a->id);
        $this->inA->delete();

        $this->assertFalse($this->passes($this->inA->id));
    }

    /** The security-relevant one: no active branch matches nothing, never everything. */
    public function test_it_fails_closed_with_no_active_branch(): void
    {
        app(BranchContext::class)->set(null);

        $this->assertFalse($this->passes($this->inA->id));
    }

    public function test_the_message_does_not_leak_whether_the_row_exists_elsewhere(): void
    {
        app(BranchContext::class)->set($this->b->id);

        $validator = Validator::make(
            ['student_id' => $this->inA->id],
            ['student_id' => [new ExistsInBranch('students')]],
        );

        // Identical wording whether the id is foreign or fictional — otherwise the difference
        // between the two answers is itself a cross-branch read.
        $this->assertSame('The selected student id is invalid.', $validator->errors()->first('student_id'));
    }
}
