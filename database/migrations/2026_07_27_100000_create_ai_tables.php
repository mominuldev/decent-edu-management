<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One chat thread. Branch-scoped like everything else, and additionally
        // owned by a user — an assistant conversation is a private working
        // session, not shared branch data.
        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->string('model');

            // Cost visibility per conversation, as the plan requires.
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedSmallInteger('message_count')->default(0);

            $table->dateTime('last_message_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'user_id', 'last_message_at'], 'ai_conversation_owner_index');
        });

        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $table->enum('role', ['user', 'assistant']);

            // What a human reads.
            $table->longText('text')->nullable();

            // What the model reads on the next turn. One question can produce
            // several API messages (answer → tool results → answer), so this
            // holds the whole exchange for this row as a list of API-shaped
            // {role, content} entries. Replaying a conversation is then a flat
            // spread of these, with no synthetic rows for the UI to hide.
            $table->json('blocks')->nullable();

            // Which tools ran, for the "how did it know that" line in the UI.
            $table->json('tool_calls')->nullable();

            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->string('stop_reason')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'id'], 'ai_message_thread_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
    }
};
