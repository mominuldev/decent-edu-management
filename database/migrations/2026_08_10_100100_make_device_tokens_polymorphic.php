<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A push registration belongs to whoever is holding the phone, and since portal logins moved
     * to their own table that is no longer always a `users` row. Left as a plain user_id, a parent
     * registering their handset would either break the foreign key or — worse, if it happened to
     * pass — be filed against the member of staff who shares their id.
     *
     * Rebuilt rather than altered: dropping a constrained column is not portable across MySQL and
     * the SQLite the suite runs on, and nothing sends push yet, so the table is a registry with
     * little in it.
     */
    public function up(): void
    {
        $rows = DB::table('device_tokens')->get();

        Schema::drop('device_tokens');

        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            // Staff or portal login. Deliberately not branch-scoped: a phone belongs to a person,
            // who may work across branches, and a device that stopped receiving notices after a
            // branch switch would be a bug nobody could explain.
            $table->morphs('owner');
            $table->enum('platform', ['ios', 'android', 'web']);
            $table->string('token', 512);
            $table->string('device_name')->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->timestamps();

            // A token identifies one install. Re-registering the same install updates the row
            // rather than accumulating duplicates, so a token hash keeps the index inside MySQL's
            // key-length limit.
            $table->string('token_hash', 64)->unique();
            $table->index(['owner_type', 'owner_id', 'platform'], 'device_token_owner_index');
        });

        foreach ($rows as $row) {
            DB::table('device_tokens')->insert([
                'owner_type' => User::class,
                'owner_id' => $row->user_id,
                'platform' => $row->platform,
                'token' => $row->token,
                'token_hash' => $row->token_hash,
                'device_name' => $row->device_name,
                'last_seen_at' => $row->last_seen_at,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);
        }
    }

    public function down(): void
    {
        // Portal registrations have no home in the old shape, so they are dropped rather than
        // reassigned to a `users` row that is not the same person.
        $rows = DB::table('device_tokens')->where('owner_type', User::class)->get();

        Schema::drop('device_tokens');

        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('platform', ['ios', 'android', 'web']);
            $table->string('token', 512);
            $table->string('device_name')->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->timestamps();

            $table->string('token_hash', 64)->unique();
            $table->index(['user_id', 'platform'], 'device_token_owner_index');
        });

        foreach ($rows as $row) {
            DB::table('device_tokens')->insert([
                'user_id' => $row->owner_id,
                'platform' => $row->platform,
                'token' => $row->token,
                'token_hash' => $row->token_hash,
                'device_name' => $row->device_name,
                'last_seen_at' => $row->last_seen_at,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);
        }
    }
};
