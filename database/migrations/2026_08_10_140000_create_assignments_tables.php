<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Homework: the daily teacher↔student↔guardian loop.
 *
 * Its absence is why the guardian portal had nothing to show between results days, and why a
 * teacher had no reason to open the application at all. It is the highest-value single addition in
 * the review, and it only became buildable once W5 gave an assignment an author who is a login.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_config_id')->constrained('class_configs')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();

            // The author, as an employee rather than a user: an assignment belongs to the teaching
            // post, and it should survive that person's login being deactivated.
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();

            $table->string('title');
            $table->text('description')->nullable();
            $table->dateTime('due_at');

            // Reuses the shared media library rather than a bespoke uploads table.
            $table->foreignId('attachment_asset_id')->nullable()->constrained('media')->nullOnDelete();

            // Draft work is invisible to families — a teacher can prepare next week's homework
            // without it appearing in the portal tonight.
            $table->enum('status', ['draft', 'published'])->default('draft');
            $table->timestamp('published_at')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // The portal's read path: "published homework for my child's class, soonest first".
            $table->index(['branch_id', 'class_config_id', 'status', 'due_at'], 'assignment_class_due_index');
        });

        Schema::create('assignment_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assignment_id')->constrained('assignments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();

            $table->timestamp('submitted_at')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('attachment_asset_id')->nullable()->constrained('media')->nullOnDelete();

            // Marks are optional: plenty of homework is checked, not scored.
            $table->decimal('marks', 6, 2)->nullable();
            $table->enum('status', ['pending', 'submitted', 'marked'])->default('pending');
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            // One row per student per assignment — the upsert key when a teacher records a batch.
            $table->unique(['assignment_id', 'student_id'], 'assignment_submission_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_submissions');
        Schema::dropIfExists('assignments');
    }
};
