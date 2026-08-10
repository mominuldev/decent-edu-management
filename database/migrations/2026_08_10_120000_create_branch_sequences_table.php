<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-branch counters for the human-facing document numbers — receipts and vouchers.
 *
 * Both used to be derived as `count(rows) + 1`, which takes no lock: two collections committing
 * at the same moment in one branch computed the same number. The unique indexes on
 * `(branch_id, receipt_no)` and `(branch_id, voucher_no)` caught the duplicate, so the outcome was
 * a 500 and a lost write rather than corruption — but on the online-payment path that 500 rolled
 * back the intent's `succeeded` status too, hiding a payment that had actually been taken.
 *
 * A row here is claimed with SELECT ... FOR UPDATE, so concurrent callers queue instead of racing.
 * Numbers are consumed, not recomputed: a rolled-back transaction leaves a gap, which is the
 * correct trade — a gap is auditable, a duplicate receipt number is not.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            // Not `key`: that is a reserved word in MySQL and only works while every query
            // remembers to quote it.
            $table->string('sequence_key', 50);
            $table->unsignedBigInteger('next_value')->default(1);
            $table->timestamps();

            $table->unique(['branch_id', 'sequence_key'], 'branch_sequence_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_sequences');
    }
};
