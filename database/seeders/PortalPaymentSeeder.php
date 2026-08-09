<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Payments\PaymentGatewayConfig;
use App\Models\Portal\PortalAccount;
use App\Models\Students\Student;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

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

        $guardian = User::firstOrCreate(
            ['email' => 'guardian@decentedu.test'],
            [
                'organization_id' => $branch->organization_id,
                'name' => $student->fathers_name ?: 'Guardian',
                'password' => Hash::make('password'),
                'status' => true,
            ],
        );

        $guardian->branches()->syncWithoutDetaching([$branch->id => ['is_default' => true]]);

        app(PermissionRegistrar::class)->setPermissionsTeamId($branch->id);
        $guardian->unsetRelation('roles');
        $guardian->syncRoles(['Guardian']);

        PortalAccount::firstOrCreate(
            ['user_id' => $guardian->id, 'student_id' => $student->id],
            ['branch_id' => $branch->id, 'relation' => 'father', 'status' => true],
        );

        $this->command?->info("Seeded portal login guardian@decentedu.test / password for {$student->name}");
    }
}
