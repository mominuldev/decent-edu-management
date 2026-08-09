<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A reusable question library, and papers assembled from it.
 *
 * Questions are owned by the branch and tagged with subject and class, so the same bank grows
 * term after term. A paper snapshots the marks it awards each question (marks_override), so
 * editing a question later never silently changes a paper that has already been printed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();

            $table->enum('type', ['mcq', 'short', 'broad', 'true_false', 'fill_blank']);
            $table->enum('difficulty', ['easy', 'medium', 'hard'])->default('medium');
            $table->decimal('marks', 5, 2)->default(1);

            $table->text('body');
            $table->text('body_bn')->nullable();
            // MCQ choices: [{ "label": "A", "text": "...", "is_correct": true }, ...]
            $table->json('options')->nullable();
            $table->text('answer')->nullable();

            $table->boolean('status')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'subject_id', 'type'], 'question_lookup_index');
            $table->index(['branch_id', 'class_id', 'difficulty'], 'question_class_difficulty_index');
        });

        Schema::create('question_papers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->nullable()->constrained('exams')->nullOnDelete();
            $table->foreignId('class_config_id')->nullable()->constrained('class_configs')->nullOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();

            $table->string('title');
            $table->decimal('total_marks', 6, 2)->default(0);
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->text('instructions')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'subject_id'], 'question_paper_subject_index');
        });

        Schema::create('question_paper_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_paper_id')->constrained('question_papers')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->unsignedInteger('serial')->default(0);
            // Snapshot: what this paper awards, which may differ from the bank's default.
            $table->decimal('marks_override', 5, 2)->nullable();

            $table->unique(['question_paper_id', 'question_id'], 'question_paper_item_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_paper_items');
        Schema::dropIfExists('question_papers');
        Schema::dropIfExists('questions');
    }
};
