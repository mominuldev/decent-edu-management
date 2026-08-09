<?php

namespace App\Listeners;

use App\Events\PayrollApproved;
use App\Models\Accounting\LedgerAccount;
use App\Models\Accounting\Voucher;
use App\Models\Accounting\VoucherEntry;
use App\Models\Payroll\PayrollItem;
use Illuminate\Support\Facades\DB;

/**
 * Payroll stays ignorant of Accounting internals, the same way Fees does (docs/03 §2.2):
 * approving a run posts one "payment" voucher — Debit Salary Expense (gross), Credit
 * Salary Deductions (anything withheld) and Credit Cash in Hand (what is actually paid out)
 * — against the auto-provisioned system chart of accounts.
 */
class PostPayrollToLedger
{
    public function handle(PayrollApproved $event): void
    {
        $run = $event->run;
        $branchId = $run->branch_id;

        // Already posted (double approval, replayed event) — nothing to do.
        if ($run->voucher_id !== null) {
            return;
        }

        $items = $run->items()->get();
        if ($items->isEmpty()) {
            return;
        }

        $gross = round($items->sum(fn (PayrollItem $i) => (float) $i->gross_salary), 2);
        $deductions = round($items->sum(fn (PayrollItem $i) => (float) $i->deduction_total), 2);
        $net = round($gross - $deductions, 2);

        if ($gross <= 0) {
            return;
        }

        $expense = LedgerAccount::systemAccount($branchId, 'SAL-EXP', 'Salary & Wages', 'expense');
        $cash = LedgerAccount::systemAccount($branchId, 'CASH', 'Cash in Hand', 'asset');
        $withheld = LedgerAccount::systemAccount($branchId, 'SAL-DED', 'Salary Deductions Payable', 'liability');

        DB::transaction(function () use ($run, $branchId, $expense, $cash, $withheld, $gross, $deductions, $net) {
            $voucher = Voucher::create([
                'branch_id' => $branchId,
                'type' => 'payment',
                'voucher_no' => Voucher::nextNumber($branchId, 'payment'),
                'date' => now()->toDateString(),
                'note' => 'Payroll '.$run->periodLabel(),
                'total' => $gross,
                'created_by' => $run->approved_by,
            ]);

            VoucherEntry::create(['voucher_id' => $voucher->id, 'ledger_account_id' => $expense->id, 'debit' => $gross, 'credit' => 0]);

            if ($deductions > 0) {
                VoucherEntry::create(['voucher_id' => $voucher->id, 'ledger_account_id' => $withheld->id, 'debit' => 0, 'credit' => $deductions]);
            }
            if ($net != 0.0) {
                VoucherEntry::create(['voucher_id' => $voucher->id, 'ledger_account_id' => $cash->id, 'debit' => 0, 'credit' => $net]);
            }

            $run->update(['voucher_id' => $voucher->id]);
        });
    }
}
