<?php

namespace App\Support;

/**
 * The permission vocabulary, in one place.
 *
 * Every module used to have exactly one permission — `<module>.manage` — so `fees.manage` was a
 * single grant covering taking cash at the counter, rewriting the fee structure for every class,
 * deleting waivers, and holding the payment gateway credentials. A school cannot describe its own
 * org chart with that: the clerk and the bursar need the same permission, so one of them is always
 * wrong.
 *
 * Three verbs now:
 *
 *   `.view`       read the module
 *   `.manage`     do the day-to-day work — collect a fee, take a register, enter marks
 *   `.configure`  change the rules the day-to-day work runs under
 *
 * `.manage` **implies** `.view` at runtime (see AppServiceProvider), so an existing installation
 * needs no data migration and no role breaks on deployment. `.configure` is new and starts granted
 * only to Admin and Super Admin — deliberately, because the point of the split is that it is not
 * handed out by default.
 */
class Permissions
{
    /** Modules that carry the full view/manage/configure set. */
    public const MODULES = [
        'academic', 'admissions', 'students', 'hr', 'routines', 'attendance',
        'examinations', 'fees', 'accounting', 'payroll', 'messaging',
        'credentials', 'cms', 'questions', 'assignments', 'users',
    ];

    /** Permissions that are already a single verb and gain nothing from the split. */
    public const STANDALONE = ['reports.view', 'audit.view', 'ai.use'];

    public const VERBS = ['view', 'manage', 'configure'];

    /** @return list<string> every permission name the application knows about */
    public static function all(): array
    {
        $names = [];

        foreach (self::MODULES as $module) {
            foreach (self::VERBS as $verb) {
                $names[] = "{$module}.{$verb}";
            }
        }

        return array_merge($names, self::STANDALONE);
    }

    /**
     * The `.manage` permission that grants this `.view`, or null when the ability is not a
     * `.view` at all.
     *
     * Used by the Gate rule that makes the implication true at runtime rather than by
     * back-filling grants into every existing database.
     */
    public static function impliedBy(string $ability): ?string
    {
        if (! str_ends_with($ability, '.view')) {
            return null;
        }

        $module = substr($ability, 0, -strlen('.view'));

        return in_array($module, self::MODULES, true) ? "{$module}.manage" : null;
    }

    /**
     * What each seeded role gets.
     *
     * `.manage` is listed without its `.view` twin on purpose — the runtime implication covers it,
     * and spelling both out would suggest the implication is not to be relied on.
     *
     * @return array<string, list<string>>
     */
    public static function roleGrants(): array
    {
        $everything = self::all();

        return [
            'Admin' => $everything,
            'Accountant' => [
                'fees.manage', 'accounting.manage', 'payroll.manage',
                'students.view', 'reports.view', 'ai.use',
            ],
            'Exam Controller' => [
                'examinations.manage', 'examinations.configure', 'questions.manage',
                'students.view', 'reports.view', 'ai.use',
            ],
            // Deliberately no `.configure` anywhere: a teacher enters marks and takes registers,
            // and the record-level policies narrow even that to their own classes.
            'Teacher' => [
                'attendance.manage', 'examinations.manage', 'assignments.manage',
                'routines.view', 'students.view', 'ai.use',
            ],
        ];
    }
}
