<?php

namespace Tests\Feature;

use App\Models\Accounting\Voucher;
use App\Models\Accounting\VoucherEntry;
use App\Models\Branch;
use App\Models\Hr\Designation;
use App\Models\Hr\Employee;
use App\Models\Organization;
use App\Models\Payroll\PayrollAdjustment;
use App\Models\Payroll\PayrollItem;
use App\Models\Payroll\PayrollRun;
use App\Support\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollTest extends TestCase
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

    private function employee(string $uid, float $salary, array $overrides = []): Employee
    {
        return Employee::create(array_merge([
            'branch_id' => $this->branch->id,
            'employee_uid' => $uid,
            'name' => 'Employee '.$uid,
            'employee_type' => 'teacher',
            'designation_id' => $this->designation->id,
            'sex' => 'male',
            'joining_date' => '2020-01-01',
            'monthly_salary' => $salary,
            'status' => 'active',
        ], $overrides));
    }

    private function generate(int $year = 2026, int $month = 8): array
    {
        return $this->postJson('/api/v1/payroll/runs/generate', ['year' => $year, 'month' => $month])
            ->assertOk()
            ->json('data');
    }

    // ---- Generation -------------------------------------------------------------------

    public function test_generation_creates_one_item_per_active_employee(): void
    {
        $this->employee('E-1', 30000);
        $this->employee('E-2', 20000);

        $data = $this->generate();

        $this->assertSame(2, $data['employee_count']);
        $this->assertEqualsWithDelta(50000, $data['total_gross'], 0.01);
        $this->assertEqualsWithDelta(50000, $data['total_net'], 0.01);
        $this->assertSame('draft', $data['status']);
    }

    public function test_regenerating_a_month_does_not_duplicate_or_double_pay(): void
    {
        $this->employee('E-1', 30000);
        $this->generate();

        // A new hire arrives after the first generation.
        $this->employee('E-2', 20000);
        $second = $this->generate();

        $this->assertSame(1, $second['added']);
        $this->assertSame(1, $second['skipped']);
        $this->assertSame(2, $second['employee_count']);
        $this->assertEqualsWithDelta(50000, $second['total_gross'], 0.01);
        $this->assertSame(1, PayrollRun::count());
        $this->assertSame(2, PayrollItem::count());
    }

    public function test_employees_who_left_before_the_month_are_excluded(): void
    {
        $this->employee('E-1', 30000);
        $this->employee('E-2', 20000, ['leaving_date' => '2026-06-30', 'status' => 'active']);

        $this->assertSame(1, $this->generate()['employee_count']);
    }

    public function test_employees_hired_after_the_month_are_excluded(): void
    {
        $this->employee('E-1', 30000);
        $this->employee('E-2', 20000, ['joining_date' => '2026-09-15']);

        $this->assertSame(1, $this->generate()['employee_count']);
    }

    public function test_resigned_employees_are_excluded(): void
    {
        $this->employee('E-1', 30000);
        $this->employee('E-2', 20000, ['status' => 'resigned']);

        $this->assertSame(1, $this->generate()['employee_count']);
    }

    // ---- Adjustments ------------------------------------------------------------------

    private function adjustment(Employee $e, string $type, float $amount, int $month = 8): PayrollAdjustment
    {
        return PayrollAdjustment::create([
            'branch_id' => $this->branch->id,
            'employee_id' => $e->id,
            'year' => 2026,
            'month' => $month,
            'type' => $type,
            'label' => ucfirst($type),
            'amount' => $amount,
        ]);
    }

    public function test_bonuses_add_to_gross_and_deductions_reduce_net(): void
    {
        $e = $this->employee('E-1', 30000);
        $this->adjustment($e, 'bonus', 5000);
        $this->adjustment($e, 'deduction', 2000);

        $data = $this->generate();

        $this->assertEqualsWithDelta(35000, $data['total_gross'], 0.01);
        $this->assertEqualsWithDelta(2000, $data['total_deductions'], 0.01);
        $this->assertEqualsWithDelta(33000, $data['total_net'], 0.01);
    }

    public function test_an_adjustment_is_consumed_once_and_not_reapplied(): void
    {
        $e = $this->employee('E-1', 30000);
        $adjustment = $this->adjustment($e, 'bonus', 5000);

        $this->generate();
        $this->assertNotNull($adjustment->fresh()->applied_run_id);

        // A second employee triggers a top-up generation; the spent bonus must not return.
        $this->employee('E-2', 10000);
        $data = $this->generate();

        $this->assertEqualsWithDelta(45000, $data['total_gross'], 0.01);
    }

    public function test_an_adjustment_for_another_month_is_ignored(): void
    {
        $e = $this->employee('E-1', 30000);
        $this->adjustment($e, 'bonus', 5000, month: 7);

        $this->assertEqualsWithDelta(30000, $this->generate(month: 8)['total_gross'], 0.01);
    }

    public function test_an_advance_larger_than_salary_leaves_a_negative_net(): void
    {
        $e = $this->employee('E-1', 10000);
        $this->adjustment($e, 'advance', 15000);

        $this->assertEqualsWithDelta(-5000, $this->generate()['total_net'], 0.01);
    }

    public function test_an_applied_adjustment_cannot_be_edited_or_deleted(): void
    {
        $e = $this->employee('E-1', 30000);
        $adjustment = $this->adjustment($e, 'bonus', 5000);
        $this->generate();

        $this->putJson("/api/v1/payroll/adjustments/{$adjustment->id}", ['amount' => 9999])->assertStatus(422);
        $this->deleteJson("/api/v1/payroll/adjustments/{$adjustment->id}")->assertStatus(422);
    }

    public function test_deleting_a_draft_run_releases_its_adjustments(): void
    {
        $e = $this->employee('E-1', 30000);
        $adjustment = $this->adjustment($e, 'bonus', 5000);
        $run = $this->generate();

        $this->deleteJson("/api/v1/payroll/runs/{$run['id']}")->assertOk();

        $this->assertNull($adjustment->fresh()->applied_run_id);
        // And it applies again on the next run for that month.
        $this->assertEqualsWithDelta(35000, $this->generate()['total_gross'], 0.01);
    }

    // ---- Approval and ledger posting ---------------------------------------------------

    public function test_approval_posts_a_balanced_payment_voucher(): void
    {
        $e = $this->employee('E-1', 30000);
        $this->adjustment($e, 'deduction', 2000);
        $run = $this->generate();

        $this->postJson("/api/v1/payroll/runs/{$run['id']}/approve")->assertOk();

        $voucher = Voucher::where('type', 'payment')->firstOrFail();
        $entries = VoucherEntry::where('voucher_id', $voucher->id)->get();

        $this->assertEqualsWithDelta(30000, (float) $entries->sum('debit'), 0.01);
        $this->assertEqualsWithDelta(30000, (float) $entries->sum('credit'), 0.01);
        // Gross debited to expense; deduction withheld as a liability; the rest paid in cash.
        $this->assertEqualsWithDelta(2000, (float) $entries->where('credit', '>', 0)->min('credit'), 0.01);
        $this->assertSame($voucher->id, PayrollRun::find($run['id'])->voucher_id);
    }

    public function test_approving_twice_is_rejected_and_posts_only_one_voucher(): void
    {
        $this->employee('E-1', 30000);
        $run = $this->generate();

        $this->postJson("/api/v1/payroll/runs/{$run['id']}/approve")->assertOk();
        $this->postJson("/api/v1/payroll/runs/{$run['id']}/approve")->assertStatus(422);

        $this->assertSame(1, Voucher::where('type', 'payment')->count());
    }

    public function test_an_approved_run_cannot_be_regenerated_or_deleted(): void
    {
        $this->employee('E-1', 30000);
        $run = $this->generate();
        $this->postJson("/api/v1/payroll/runs/{$run['id']}/approve")->assertOk();

        $this->postJson('/api/v1/payroll/runs/generate', ['year' => 2026, 'month' => 8])->assertStatus(422);
        $this->deleteJson("/api/v1/payroll/runs/{$run['id']}")->assertStatus(422);
    }

    public function test_an_empty_run_cannot_be_approved(): void
    {
        $run = $this->generate();

        $this->postJson("/api/v1/payroll/runs/{$run['id']}/approve")->assertStatus(422);
    }

    public function test_only_an_approved_run_can_be_marked_paid(): void
    {
        $this->employee('E-1', 30000);
        $run = $this->generate();

        $this->postJson("/api/v1/payroll/runs/{$run['id']}/mark-paid")->assertStatus(422);

        $this->postJson("/api/v1/payroll/runs/{$run['id']}/approve")->assertOk();
        $this->postJson("/api/v1/payroll/runs/{$run['id']}/mark-paid")
            ->assertOk()
            ->assertJsonPath('data.status', 'paid');
    }

    // ---- Isolation ---------------------------------------------------------------------

    public function test_generation_ignores_another_branch_employees(): void
    {
        $other = Branch::create([
            'organization_id' => $this->branch->organization_id, 'name' => 'Second', 'code' => 'SEC',
        ]);
        $otherDesignation = Designation::withoutGlobalScope('branch')->forceCreate([
            'branch_id' => $other->id, 'name' => 'Clerk', 'serial' => 1,
        ]);
        Employee::withoutGlobalScope('branch')->forceCreate([
            'branch_id' => $other->id,
            'employee_uid' => 'X-1',
            'name' => 'Outsider',
            'employee_type' => 'staff',
            'designation_id' => $otherDesignation->id,
            'sex' => 'male',
            'joining_date' => '2020-01-01',
            'monthly_salary' => 99000,
            'status' => 'active',
        ]);

        $this->employee('E-1', 30000);

        $data = $this->generate();
        $this->assertSame(1, $data['employee_count']);
        $this->assertEqualsWithDelta(30000, $data['total_gross'], 0.01);
    }
}
