<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A bulk import, tracked so it can run off the request thread.
 *
 * Student registration was capped at 100 rows and employee imports at 500, both processed
 * synchronously — so a school onboarding 1,200 students had to perform twelve sequential uploads,
 * each able to time out. That is the first real task a new customer does, and it happens exactly
 * once, at the moment they are deciding whether the migration was a good idea.
 *
 * The rows are stored on the batch rather than the uploaded file: parsing and header validation
 * stay in the request (where a malformed file can still be rejected immediately with a useful
 * message), and the job does only the work that is slow.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('status', 20)->default('queued');

            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);

            // The parsed rows, and whatever the import needs besides them (for students: the
            // academic year and class config every row is enrolled into).
            $table->longText('rows')->nullable();
            $table->json('context')->nullable();

            // Per-row failures, each with its line number and reason.
            $table->json('errors')->nullable();
            $table->text('error_message')->nullable();

            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'type', 'status'], 'import_batch_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
    }
};
