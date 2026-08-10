<?php

namespace App\Policies;

use App\Models\Examinations\ClassTeacherConfig;
use App\Models\Hr\SubjectTeacher;
use App\Models\User;
use App\Support\Permissions;

/**
 * "Only your own" — the question route middleware cannot ask.
 *
 * `permission:attendance.manage` can say whether someone may take a register; it cannot say
 * *whose*. So a Teacher-role user could mark any class in the branch, and one holding
 * `examinations.manage` could overwrite marks for subjects they do not teach. That was not an
 * oversight in the gating so much as a missing fact: until W5 there was no way to resolve an
 * employee from a login, so ownership could not be computed at all.
 *
 * The shape of every check here:
 *
 *   1. `.configure` on the module means this is an administrator — an exam controller fixing a
 *      mistake, a head teacher covering an absence. Ownership does not apply to them.
 *   2. No employment record means the login is not a teacher (an owner, a bookkeeper). Also
 *      unrestricted — their module permission is the whole answer.
 *   3. Otherwise they are a teacher, and the answer comes from the tables the office already
 *      maintains: `subject_teacher` for subjects, `class_teacher_configs` for whole classes.
 *
 * Super Admin never reaches here — `Gate::before` in AppServiceProvider answers first.
 */
class TeachingPolicy
{
    /** May this user enter marks for this subject in this class? */
    public function enterMarks(User $user, int $classConfigId, int $subjectId): bool
    {
        if ($this->isUnrestricted($user, 'examinations')) {
            return true;
        }

        return SubjectTeacher::where('employee_id', $this->employeeId($user))
            ->where('class_config_id', $classConfigId)
            ->where('subject_id', $subjectId)
            ->exists();
    }

    /**
     * May this user take the register for this class?
     *
     * Class teacher only. Taking the register is a class-teacher duty — a subject teacher who sees
     * the class for one period a week is not the person who marks it absent for the day.
     */
    public function takeAttendance(User $user, int $classConfigId): bool
    {
        if ($this->isUnrestricted($user, 'attendance')) {
            return true;
        }

        return ClassTeacherConfig::where('employee_id', $this->employeeId($user))
            ->where('class_config_id', $classConfigId)
            ->exists();
    }

    /**
     * Whether ownership applies to this user at all for the given module.
     *
     * `.configure` is the administrator signal: it is granted to Admin and Super Admin only, and
     * deliberately not to Teacher — see {@see Permissions::roleGrants()}.
     */
    private function isUnrestricted(User $user, string $module): bool
    {
        return $user->can("{$module}.configure") || $user->currentEmployee() === null;
    }

    private function employeeId(User $user): ?int
    {
        return $user->currentEmployee()?->id;
    }
}
