<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One table for every login that belongs to a family rather than to the school.
     *
     * Until now a guardian login was an ordinary `users` row carrying the "Guardian" role, and the
     * only thing keeping it off the administrative surface was a permission check — a rule that had
     * to be remembered every time an endpoint was written, and was in fact forgotten once already
     * (see the note under W9 in docs/13). A separate table makes the separation structural: a
     * request authenticated as a portal user cannot resolve to a staff account, whatever a route
     * forgets to declare.
     *
     * Students and guardians share this table because they are the same kind of thing here — a
     * person who may read one child's record — and differ only in `type` and in which `relation`
     * their portal_accounts rows carry.
     *
     * Login is by `username`, not email: most students and many parents in a Bangladeshi school
     * have no email address at all. Email stays as an optional contact/recovery field.
     */
    public function up(): void
    {
        Schema::create('portal_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            // A portal login belongs to exactly one branch. The portal has no branch switcher and
            // EnsurePortalScope only ever sees accounts in the active branch, so storing it here
            // costs nothing and removes any need for the branch_user pivot on this side.
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['student', 'guardian'])->default('guardian');

            $table->string('username');
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->string('avatar_path')->nullable();

            $table->boolean('status')->default(true);
            $table->boolean('must_reset_password')->default(true);
            $table->dateTime('last_login_at')->nullable();

            // The member of staff who issued the login. Points at `users` — the two tables are
            // separate populations, and this is the one place they legitimately meet.
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->rememberToken();
            $table->timestamps();

            // Scoped to the organisation, not global: two schools on one installation may each
            // have a parent using the same phone number as a username.
            $table->unique(['organization_id', 'username'], 'portal_user_org_username_unique');
            $table->unique(['organization_id', 'email'], 'portal_user_org_email_unique');
            $table->index(['branch_id', 'type'], 'portal_user_branch_type_index');
        });

        $this->migrateExistingGuardianLogins();
    }

    /**
     * Moves the logins issued under the old model into the new table and repoints
     * portal_accounts at them.
     *
     * portal_accounts is rebuilt rather than altered because dropping a constrained column is not
     * portable across MySQL and the SQLite the test suite runs on; the table holds one row per
     * (login, child) and is small enough that a copy is the simplest correct thing.
     */
    private function migrateExistingGuardianLogins(): void
    {
        $accounts = DB::table('portal_accounts')->get();

        // old users.id => new portal_users.id
        $map = [];

        foreach ($accounts->unique('user_id') as $row) {
            $user = DB::table('users')->where('id', $row->user_id)->first();

            if (! $user) {
                continue;
            }

            $branch = DB::table('branches')->where('id', $row->branch_id)->first();

            $map[$user->id] = DB::table('portal_users')->insertGetId([
                'organization_id' => $user->organization_id ?? $branch?->organization_id,
                'branch_id' => $row->branch_id,
                'type' => $row->relation === 'self' ? 'student' : 'guardian',
                // Their email was their login identifier before, so it stays one.
                'username' => $user->email,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'password' => $user->password,
                'avatar_path' => $user->avatar_path,
                'status' => $user->status,
                'must_reset_password' => $user->must_reset_password,
                'created_at' => $user->created_at,
                'updated_at' => $user->updated_at,
            ]);
        }

        Schema::drop('portal_accounts');

        Schema::create('portal_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('portal_user_id')->constrained('portal_users')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->enum('relation', ['self', 'father', 'mother', 'guardian'])->default('guardian');
            $table->boolean('status')->default(true);
            $table->dateTime('last_login_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['portal_user_id', 'student_id'], 'portal_account_user_student_unique');
            $table->index(['branch_id', 'student_id'], 'portal_account_student_index');
        });

        foreach ($accounts as $row) {
            if (! isset($map[$row->user_id])) {
                continue;
            }

            DB::table('portal_accounts')->insert([
                'branch_id' => $row->branch_id,
                'portal_user_id' => $map[$row->user_id],
                'student_id' => $row->student_id,
                'relation' => $row->relation,
                'status' => $row->status,
                'last_login_at' => $row->last_login_at,
                'created_by' => $row->created_by,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);
        }

        if ($map === []) {
            return;
        }

        // The old rows are left in `users` rather than deleted: one of them may belong to a
        // teacher whose own child attends the school, and deleting that would take their staff
        // account with it. Deactivating and unassigning the role is enough to close the old door.
        DB::table('users')->whereIn('id', array_keys($map))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->whereColumn('model_has_roles.model_id', 'users.id')
                ->where('model_has_roles.model_type', 'App\Models\User')
                ->where('roles.name', '!=', 'Guardian'))
            ->update(['status' => false]);

        $guardianRoleIds = DB::table('roles')->where('name', 'Guardian')->pluck('id');

        DB::table('model_has_roles')
            ->whereIn('role_id', $guardianRoleIds)
            ->where('model_type', 'App\Models\User')
            ->whereIn('model_id', array_keys($map))
            ->delete();
    }

    public function down(): void
    {
        Schema::drop('portal_accounts');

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

        Schema::dropIfExists('portal_users');
    }
};
