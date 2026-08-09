<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Links a login to the student whose record it may read. Portal users are ordinary
        // `users` rows holding only the portal.access permission — no new guard, no new session
        // mechanism, no OTP (improvement plan A2). This table is the entire authorisation model
        // for the portal: no row, no access.
        //
        // A guardian with two children gets two rows. Which of them a request reads is chosen by
        // an explicit student_id parameter validated against these rows — never trusted directly.
        Schema::create('portal_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->enum('relation', ['self', 'father', 'mother', 'guardian'])->default('guardian');
            $table->boolean('status')->default(true);
            $table->dateTime('last_login_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'student_id'], 'portal_account_user_student_unique');
            $table->index(['branch_id', 'student_id'], 'portal_account_student_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_accounts');
    }
};
