<?php

namespace Tests\Feature;

use App\Models\Academic\AcademicYear;
use App\Models\Academic\ClassConfig;
use App\Models\Academic\SchoolClass;
use App\Models\Academic\Section;
use App\Models\Academic\Shift;
use App\Models\Accounting\Voucher;
use App\Models\Branch;
use App\Models\Fees\FeeCollection;
use App\Models\Fees\FeeHead;
use App\Models\Fees\FeeSubHead;
use App\Models\Fees\StudentFee;
use App\Models\Organization;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use App\Support\BranchContext;
use App\Support\BranchSequence;
use App\Support\Fees\FeeCollector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Release gate for W3: receipt and voucher numbers come from a locked per-branch sequence, so a
 * number is never issued twice, and an existing installation carries on from where it left off
 * rather than restarting at 1 underneath rows it already has.
 */
class DocumentNumberingTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Student $student;

    private ClassConfig $classConfig;

    private AcademicYear $year;

    private FeeSubHead $subHead;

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

        $this->student = Student::create([
            'branch_id' => $this->branch->id, 'student_uid' => 'STU-A', 'name' => 'Student A',
            'sex' => 'male', 'fathers_name' => 'F', 'mothers_name' => 'M', 'status' => 'active',
        ]);
        Enrollment::create([
            'branch_id' => $this->branch->id, 'student_id' => $this->student->id,
            'academic_year_id' => $this->year->id, 'class_config_id' => $this->classConfig->id,
            'roll' => '1', 'is_current' => true,
        ]);

        $head = FeeHead::create(['branch_id' => $this->branch->id, 'name' => 'Tuition']);
        $this->subHead = FeeSubHead::create([
            'branch_id' => $this->branch->id, 'fee_head_id' => $head->id, 'name' => 'Monthly',
        ]);
    }

    /**
     * `student_fees` is unique on (student, sub-head, year), so each fee needs its own sub-head —
     * one instalment line per fee, which is how the real data is shaped anyway.
     */
    private function newFee(float $amount = 100): StudentFee
    {
        $subHead = FeeSubHead::create([
            'branch_id' => $this->branch->id,
            'fee_head_id' => $this->subHead->fee_head_id,
            'name' => 'Instalment '.uniqid(),
        ]);

        return StudentFee::create([
            'branch_id' => $this->branch->id, 'student_id' => $this->student->id,
            'class_config_id' => $this->classConfig->id, 'fee_sub_head_id' => $subHead->id,
            'academic_year_id' => $this->year->id, 'payable_amount' => $amount,
        ]);
    }

    private function collect(float $amount = 100): FeeCollection
    {
        $fee = $this->newFee($amount);

        return app(FeeCollector::class)->collect(
            branchId: $this->branch->id,
            studentId: $this->student->id,
            items: [['student_fee_id' => $fee->id, 'amount' => $amount]],
            paymentMethod: 'cash',
        );
    }

    public function test_receipt_numbers_are_unique_and_sequential(): void
    {
        $numbers = collect(range(1, 12))->map(fn () => $this->collect()->receipt_no);

        $this->assertSame($numbers->unique()->count(), $numbers->count(), 'Every receipt number must be distinct.');
        $this->assertSame('RCPT-000001', $numbers->first());
        $this->assertSame('RCPT-000012', $numbers->last());
    }

    /**
     * The old scheme was count()+1, which restarts underneath any row that was deleted or entered
     * by hand. Seeding from the highest number actually present is what stops a fresh sequence
     * colliding with the receipts an existing school already holds.
     */
    public function test_the_sequence_starts_above_the_highest_existing_number(): void
    {
        FeeCollection::create([
            'branch_id' => $this->branch->id, 'student_id' => $this->student->id,
            'receipt_no' => 'RCPT-000487', 'collected_at' => now(), 'total_amount' => 0,
            'payment_method' => 'cash',
        ]);

        $this->assertSame('RCPT-000488', $this->collect()->receipt_no);
    }

    public function test_sequences_are_independent_per_branch(): void
    {
        $first = $this->collect()->receipt_no;

        $other = Branch::create([
            'organization_id' => $this->branch->organization_id, 'name' => 'Second', 'code' => 'SEC',
        ]);

        $this->assertSame(1, BranchSequence::next($other->id, 'receipt'));
        $this->assertSame('RCPT-000001', $first);
    }

    public function test_voucher_numbers_are_unique_per_type(): void
    {
        // Each collection posts a `receive` voucher through the FeeCollected listener.
        $numbers = collect(range(1, 5))->map(fn () => $this->collect())
            ->map(fn (FeeCollection $c) => Voucher::withoutBranchScope()->findOrFail($c->fresh()->voucher_id)->voucher_no);

        $this->assertSame($numbers->unique()->count(), $numbers->count(), 'Every voucher number must be distinct.');
        $this->assertSame('RV-000001', $numbers->first());
        $this->assertSame('RV-000005', $numbers->last());

        // A different type keeps its own counter.
        $this->assertSame('PV-000001', Voucher::nextNumber($this->branch->id, 'payment'));
    }

    /**
     * Vouchers are soft-deleted, so their numbers stay spent — the unique index still holds
     * against a trashed row. Seeding from `withTrashed()` is what keeps the two in agreement.
     */
    public function test_a_soft_deleted_voucher_does_not_release_its_number(): void
    {
        $collection = $this->collect();
        $voucher = Voucher::withoutBranchScope()->findOrFail($collection->fresh()->voucher_id);
        $this->assertSame('RV-000001', $voucher->voucher_no);

        $voucher->delete();

        $this->assertSame('RV-000002', Voucher::nextNumber($this->branch->id, 'receive'));
    }
}
