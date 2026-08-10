<?php

namespace Database\Seeders;

use App\Models\Academic\AcademicYear;
use App\Models\Academic\Category;
use App\Models\Academic\ClassConfig;
use App\Models\Academic\Group;
use App\Models\Academic\SchoolClass;
use App\Models\Academic\Section;
use App\Models\Academic\Shift;
use App\Models\Academic\Subject;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        // Global (team-less) role context for foundational roles.
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);

        $org = Organization::firstOrCreate(
            ['slug' => 'decentedu-group'],
            ['name' => 'DecentEdu Group', 'status' => true],
        );

        $branchNames = [
            'IT School',
            'College',
            'NSBATI High School',
        ];

        $branches = collect($branchNames)->map(function (string $name, int $i) use ($org) {
            $branch = Branch::withTrashed()->firstOrCreate(
                ['organization_id' => $org->id, 'code' => 'BR'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT)],
                ['name' => $name, 'status' => true],
            );
            if ($branch->trashed()) {
                $branch->restore();
            }

            return $branch;
        });

        // Global role definitions (team_id null); assignments are per-branch below.
        // No "Guardian" role: families live in portal_users behind their own guard, and hold no
        // roles or permissions at all — what they may read is their portal_accounts rows.
        $roles = collect(['Super Admin', 'Admin', 'Accountant', 'Exam Controller', 'Teacher'])
            ->mapWithKeys(fn (string $r) => [$r => Role::firstOrCreate(['name' => $r, 'guard_name' => 'web'])]);

        $this->seedPermissions($roles);

        $admin = User::firstOrCreate(
            ['email' => 'demo@decentedu.test'],
            [
                'organization_id' => $org->id,
                'name' => 'Admin',
                'password' => Hash::make('password'),
                'status' => true,
            ],
        );

        // Attach all branches; pin the first as default.
        $sync = $branches->mapWithKeys(fn (Branch $b, int $i) => [$b->id => ['is_default' => $i === 0]]);
        $admin->branches()->sync($sync);

        // Assign Super Admin within each branch's team context (team_id = branch id).
        foreach ($branches as $branch) {
            app(PermissionRegistrar::class)->setPermissionsTeamId($branch->id);
            if (! $admin->hasRole($roles['Super Admin'])) {
                $admin->assignRole($roles['Super Admin']);
            }
        }

        // Academic reference data for the first branch so the UI has content.
        $this->seedAcademic($branches->first());

        // Sample students (with enrollments and guardians) for the first branch.
        $this->call(StudentSeeder::class);

        // Sample admission drive, quotas & applications (pending → selected/waiting/rejected).
        $this->call(AdmissionsSeeder::class);

        // Sample HR/staff data (designations, sections, employees, subject-teacher assignments).
        $this->call(HrSeeder::class);

        // Sample routines & attendance data (periods, class routines, holidays, devices, attendance history).
        $this->call(RoutineAttendanceSeeder::class);

        // Sample examinations data (exams, mark configs, marks, results processing).
        $this->call(ExaminationSeeder::class);

        // Sample finance data (fees, accounting, vouchers, collections).
        $this->call(FinanceSeeder::class);

        // Sample communications, credentials & CMS data (SMS, templates, certificates, website).
        $this->call(CommsCredentialsCmsSeeder::class);

        // Bangladesh national holidays, so every branch starts with a working calendar.
        $this->call(BangladeshHolidaySeeder::class);

        // A guardian portal login (portal_users) and a simulated payment gateway.
        $this->call(PortalPaymentSeeder::class);

        // Public marketing-site pages + header menu mirroring the Next.js frontend routes.
        $this->call(PublicSitePagesSeeder::class);

        $this->command?->info('Seeded demo org, '.$branches->count().' branches, and demo@decentedu.test / password');
    }

    /**
     * Module-level permissions (coarse: one per module, not per CRUD action — doc 10 open
     * question #3 flags the fuller role/permission model as unconfirmed). Super Admin gets
     * no explicit grants; it bypasses every check via Gate::before in AppServiceProvider.
     */
    private function seedPermissions(Collection $roles): void
    {
        $all = [
            'academic.manage', 'admissions.manage', 'students.manage', 'hr.manage', 'routines.manage',
            'attendance.manage', 'examinations.manage', 'fees.manage', 'accounting.manage', 'payroll.manage',
            'messaging.manage', 'credentials.manage', 'cms.manage', 'reports.view', 'questions.manage',
            'users.manage', 'audit.view', 'ai.use',
        ];

        collect($all)->each(fn (string $p) => Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));

        // The portal used to be gated by a `portal.access` permission on an ordinary user. It is
        // now gated by which table the login is in, so the permission is removed rather than left
        // lying around to be granted to an administrator by accident.
        Permission::where('name', 'portal.access')->delete();
        Role::where('name', 'Guardian')->delete();

        $grants = [
            'Admin' => $all,
            'Accountant' => ['fees.manage', 'accounting.manage', 'payroll.manage', 'reports.view', 'ai.use'],
            'Exam Controller' => ['examinations.manage', 'questions.manage', 'reports.view', 'ai.use'],
            'Teacher' => ['attendance.manage', 'routines.manage', 'examinations.manage', 'ai.use'],
        ];

        foreach ($grants as $roleName => $permissions) {
            $roles[$roleName]->syncPermissions($permissions);
        }
    }

    private function seedAcademic(Branch $branch): void
    {
        // Scope creates to this branch (BelongsToBranch auto-fills branch_id).
        app(BranchContext::class)->set($branch->id);

        AcademicYear::firstOrCreate(['name' => '2026'], ['is_current' => true, 'serial' => 1]);
        AcademicYear::firstOrCreate(['name' => '2025'], ['serial' => 2]);

        $classes = ['Six', 'Seven', 'Eight', 'Nine', 'Ten'];
        foreach ($classes as $i => $c) {
            SchoolClass::firstOrCreate(['name' => $c], ['serial' => $i + 1]);
        }
        foreach (['Morning', 'Day'] as $i => $s) {
            Shift::firstOrCreate(['name' => $s], ['serial' => $i + 1]);
        }
        foreach (['A', 'B', 'C'] as $i => $s) {
            Section::firstOrCreate(['name' => $s], ['serial' => $i + 1]);
        }
        foreach (['Science', 'Business Studies', 'Humanities'] as $i => $g) {
            Group::firstOrCreate(['name' => $g], ['serial' => $i + 1]);
        }
        foreach (['General', 'Residential'] as $i => $c) {
            Category::firstOrCreate(['name' => $c], ['serial' => $i + 1]);
        }
        foreach (['Bangla 1st', 'Bangla 2nd', 'English 1st', 'English 2nd', 'Mathematics', 'Science', 'ICT', 'Religion'] as $i => $sub) {
            Subject::firstOrCreate(['name' => $sub], ['serial' => $i + 1]);
        }

        // Class configs: each class in the Day shift, section A.
        $day = Shift::where('name', 'Day')->first();
        $secA = Section::where('name', 'A')->first();
        foreach (SchoolClass::orderBy('serial')->get() as $i => $class) {
            ClassConfig::firstOrCreate(
                ['class_id' => $class->id, 'shift_id' => $day->id, 'section_id' => $secA->id],
                ['serial' => $i + 1],
            );
        }

        app(BranchContext::class)->set(null);
    }
}
