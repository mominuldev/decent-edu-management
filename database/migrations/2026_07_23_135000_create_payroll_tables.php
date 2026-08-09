<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly salary processing. A run is one branch-month; its items are the per-employee
 * payslip lines, snapshotted at generation time so a later salary change never rewrites
 * history. Adjustments (bonus/deduction/advance) are captured against an employee-month
 * and folded in when that month is generated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();

            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month'); // 1-12

            // draft: editable. approved: posted to the ledger, locked. paid: money has left.
            $table->enum('status', ['draft', 'approved', 'paid'])->default('draft');

            $table->decimal('total_gross', 14, 2)->default(0);
            $table->decimal('total_deductions', 14, 2)->default(0);
            $table->decimal('total_net', 14, 2)->default(0);
            $table->unsignedInteger('employee_count')->default(0);

            $table->text('note')->nullable();
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();

            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            // One run per branch-month: re-generating tops up an existing run rather than
            // creating a second one that would double-pay everybody.
            $table->unique(['branch_id', 'year', 'month'], 'payroll_run_period_unique');
            $table->index(['branch_id', 'status'], 'payroll_run_status_index');
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();

            // Snapshot of the employee's salary at generation time.
            $table->decimal('basic_salary', 12, 2)->default(0);
            $table->decimal('allowance_total', 12, 2)->default(0);
            $table->decimal('deduction_total', 12, 2)->default(0);
            $table->decimal('gross_salary', 12, 2)->default(0);
            $table->decimal('net_salary', 12, 2)->default(0);

            // Itemised breakdown: [{label, amount, adjustment_id?}, ...]
            $table->json('allowances')->nullable();
            $table->json('deductions')->nullable();

            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['payroll_run_id', 'employee_id'], 'payroll_item_employee_unique');
            $table->index(['branch_id', 'employee_id'], 'payroll_item_employee_index');
        });

        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();

            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');

            $table->enum('type', ['bonus', 'allowance', 'deduction', 'advance']);
            $table->string('label');
            $table->decimal('amount', 12, 2);
            $table->text('note')->nullable();

            // Stamped when the run covering this month is generated, so an adjustment can't
            // silently apply twice and it stays visible that it has already been consumed.
            $table->foreignId('applied_run_id')->nullable()->constrained('payroll_runs')->nullOnDelete();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'employee_id', 'year', 'month'], 'payroll_adjustment_period_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_adjustments');
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payroll_runs');
    }
};
