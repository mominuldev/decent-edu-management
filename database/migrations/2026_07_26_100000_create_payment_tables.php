<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Per-branch gateway credentials. Kept out of branches.settings on purpose: that blob is
        // returned wholesale by GET settings/branch, and merchant secrets must never reach the
        // SPA. Here the whole credential set is a single encrypted column (cast
        // 'encrypted:array' on the model), and the API only ever returns a masked summary.
        Schema::create('payment_gateway_configs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->enum('provider', ['bkash', 'nagad', 'sslcommerz']);
            $table->boolean('is_enabled')->default(false);
            $table->enum('mode', ['sandbox', 'live'])->default('sandbox');
            $table->text('credentials')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'provider'], 'payment_gateway_branch_provider_unique');
        });

        // One row per attempt to pay dues online. The intent is the durable record the webhook
        // reconciles against — it is created *before* the payer leaves for the gateway, so a
        // payment that succeeds at the provider but never comes back is still visible here
        // rather than silently lost.
        Schema::create('payment_intents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->enum('provider', ['bkash', 'nagad', 'sslcommerz']);

            // Our merchant-side id, sent to the provider and echoed back. Globally unique, not
            // per-branch: the webhook arrives unauthenticated with no branch context, so this is
            // the only handle it has to find the intent.
            $table->string('reference')->unique();

            // The provider's own transaction id. Nullable until the provider tells us one, and
            // the idempotency key for webhook replays once it is set.
            $table->string('provider_ref')->nullable();

            $table->decimal('amount', 10, 2);
            $table->enum('status', ['pending', 'processing', 'succeeded', 'failed', 'cancelled'])->default('pending');

            // The student_fee_id => amount breakdown this payment is meant to settle, captured at
            // creation. Re-read at settlement rather than recomputed, so a due that changed while
            // the payer was on the gateway cannot silently redirect their money.
            $table->json('items');
            $table->json('payload')->nullable();      // last raw provider response/callback
            $table->string('failure_reason')->nullable();

            $table->foreignId('fee_collection_id')->nullable()->constrained('fee_collections')->nullOnDelete();
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();

            // Webhook idempotency. MySQL allows many NULLs in a unique index, so intents that
            // never reached the provider don't collide with each other.
            $table->unique(['provider', 'provider_ref'], 'payment_intent_provider_ref_unique');
            $table->index(['branch_id', 'status', 'created_at'], 'payment_intent_status_index');
            $table->index(['branch_id', 'student_id'], 'payment_intent_student_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_intents');
        Schema::dropIfExists('payment_gateway_configs');
    }
};
