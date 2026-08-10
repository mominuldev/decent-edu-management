<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The portal's first write that is not a payment.
 *
 * Attendance has recorded `leave` as a status since the beginning, but nothing requested,
 * approved or tracked one — so the conversation happened by phone and the office typed the result
 * in. A read-only portal gets checked around results day and forgotten; one that handles leave
 * gets checked weekly, and that is what makes an SMS budget shrink.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();

            // Who asked. A guardian or the student themselves — both are portal_users.
            $table->foreignId('portal_user_id')->nullable()->constrained('portal_users')->nullOnDelete();

            $table->date('from_date');
            $table->date('to_date');
            $table->text('reason');

            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->text('decision_note')->nullable();
            // The member of staff who decided — usually the class teacher.
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();

            $table->timestamps();

            // The two reads: "my child's requests" and "what is waiting for me to decide".
            $table->index(['branch_id', 'student_id', 'status'], 'leave_request_student_index');
            $table->index(['branch_id', 'status', 'from_date'], 'leave_request_queue_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_leave_requests');
    }
};
