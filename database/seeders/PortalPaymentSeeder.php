<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Payments\PaymentGatewayConfig;
use App\Models\Portal\PortalAccount;
use App\Models\Portal\PortalUser;
use App\Models\Students\Student;
use App\Support\BranchContext;
use Illuminate\Database\Seeder;

/**
 * A working guardian login and an enabled (simulated) payment gateway, so `migrate:fresh --seed`
 * produces a portal someone can actually sign into and a payment they can actually complete.
 */
class PortalPaymentSeeder extends Seeder
{
    public function run(): void
    {
        $branch = Branch::orderBy('id')->first();

        if (! $branch) {
            return;
        }

        app(BranchContext::class)->set($branch->id);

        // Sandbox with no credentials = the built-in simulator, which is exactly what a demo
        // wants: the whole payment path works, no merchant account required.
        PaymentGatewayConfig::firstOrCreate(
            ['branch_id' => $branch->id, 'provider' => 'sslcommerz'],
            ['is_enabled' => true, 'mode' => 'sandbox', 'credentials' => []],
        );

        $student = Student::orderBy('id')->first();

        if (! $student) {
            return;
        }

        // A guardian and the student themselves — one table, two rows, distinguished by `type`.
        $guardian = PortalUser::firstOrCreate(
            ['organization_id' => $branch->organization_id, 'username' => 'guardian'],
            [
                'branch_id' => $branch->id,
                'type' => 'guardian',
                'name' => $student->fathers_name ?: 'Guardian',
                'email' => 'guardian@decentedu.test',
                'phone' => $student->father_mobile ?: $student->mobile,
                'password' => 'password',
                'status' => true,
                'must_reset_password' => false,
            ],
        );

        $pupil = PortalUser::firstOrCreate(
            ['organization_id' => $branch->organization_id, 'username' => $student->student_uid],
            [
                'branch_id' => $branch->id,
                'type' => 'student',
                'name' => $student->name,
                'phone' => $student->mobile,
                'password' => 'password',
                'status' => true,
                'must_reset_password' => false,
            ],
        );

        PortalAccount::firstOrCreate(
            ['portal_user_id' => $guardian->id, 'student_id' => $student->id],
            ['branch_id' => $branch->id, 'relation' => 'father', 'status' => true],
        );

        PortalAccount::firstOrCreate(
            ['portal_user_id' => $pupil->id, 'student_id' => $student->id],
            ['branch_id' => $branch->id, 'relation' => 'self', 'status' => true],
        );

        $this->command?->info("Seeded portal logins 'guardian' and '{$student->student_uid}' / password for {$student->name}");
    }
}
