<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bulk marketing SMS, kept separate from transactional messaging so credits, consent and
 * throttling can be governed differently — a fee reminder and an admission advertisement are
 * not the same thing even though they travel the same wire.
 *
 * Delivery reuses sms_batches / sms_messages; a campaign owns the audience definition and the
 * decision to send, not a parallel pipeline.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();

            $table->string('name');
            $table->text('body');

            // all       — every active contact
            // type      — contacts of one type (student, guardian, employee, custom)
            // custom    — an explicit list of numbers held in audience_filter
            $table->enum('audience_type', ['all', 'type', 'custom'])->default('all');
            $table->json('audience_filter')->nullable();

            $table->enum('status', ['draft', 'scheduled', 'sending', 'sent', 'failed'])->default('draft');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();

            $table->unsignedInteger('recipient_count')->default(0);
            $table->decimal('estimated_cost', 10, 2)->default(0);
            $table->foreignId('sms_batch_id')->nullable()->constrained('sms_batches')->nullOnDelete();

            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'status'], 'campaign_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
    }
};
