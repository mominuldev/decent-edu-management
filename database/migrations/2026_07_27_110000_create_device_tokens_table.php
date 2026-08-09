<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Push registrations for a future mobile client. Deliberately not
        // branch-scoped: a phone belongs to a person, who may work across
        // branches, and a device that stopped receiving notices after a branch
        // switch would be a bug nobody could explain.
        //
        // Nothing sends push in this codebase yet — this is the registry a
        // sender will read when one is built (docs/13 W13).
        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('platform', ['ios', 'android', 'web']);
            $table->string('token', 512);
            $table->string('device_name')->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->timestamps();

            // A token identifies one install. Re-registering the same install
            // updates the row rather than accumulating duplicates, so a token
            // hash keeps the index inside MySQL's key-length limit.
            $table->string('token_hash', 64)->unique();
            $table->index(['user_id', 'platform'], 'device_token_owner_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_tokens');
    }
};
