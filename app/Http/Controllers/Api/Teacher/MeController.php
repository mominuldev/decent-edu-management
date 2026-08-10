<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Academic\ClassConfig;
use App\Models\Attendance\Holiday;
use App\Models\Attendance\StudentAttendance;
use App\Models\Examinations\ClassTeacherConfig;
use App\Models\Examinations\MarkConfig;
use App\Models\Hr\Employee;
use App\Models\Hr\SubjectTeacher;
use App\Models\Routines\ClassRoutine;
use App\Models\Students\Enrollment;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

/**
 * What the signed-in member of staff personally has to do.
 *
 * Every route here derives the employee from the session and **takes no employee id** — the same
 * shape as the guardian portal, where the absence of a parameter is what makes widening access
 * impossible. Before this existed a teacher had no "my classes" at all: every screen asked them to
 * pick from the full branch-wide list, and `routines/teachers/{employeeId}` required them to know
 * their own numeric id.
 *
 * Ownership is read from the same tables the office already maintains — `subject_teacher` for
 * subjects and `class_teacher_configs` for whole classes — so nothing new has to be kept in step.
 * These endpoints report ownership; W10 is what will *enforce* it on the write paths.
 */
class MeController extends Controller
{
    /**
     * The employee record behind this login.
     *
     * 409, not 404: nothing is missing that the caller asked for — their account simply is not
     * configured for this yet, which is a state an administrator fixes. It also matters
     * practically, since the exception handler flattens every 404 to "Resource not found." and the
     * whole value of this message is naming the fix. Same reasoning as `BranchContext::idOrFail()`.
     */
    private function employee(): Employee
    {
        $employee = auth()->user()?->currentEmployee();

        abort_if(
            $employee === null,
            409,
            'This login is not linked to an employee record in this branch. Ask an administrator to link it.',
        );

        return $employee;
    }

    /** Identity plus the counts the teacher home leads with. */
    public function profile(): JsonResponse
    {
        $employee = $this->employee();
        $classConfigIds = $this->classConfigIds($employee);

        return ApiResponse::success([
            'employee' => [
                'id' => $employee->id,
                'employee_uid' => $employee->employee_uid,
                'name' => $employee->name,
                'employee_type' => $employee->employee_type,
                'designation' => $employee->designation?->name,
                'photo_path' => $employee->photo_path,
            ],
            'counts' => [
                'classes' => $classConfigIds->count(),
                'subjects' => SubjectTeacher::where('employee_id', $employee->id)->distinct()->count('subject_id'),
                'periods_today' => ClassRoutine::where('employee_id', $employee->id)
                    ->where('day_of_week', $this->today())
                    ->count(),
            ],
        ], 'Profile retrieved.');
    }

    /** My timetable — the whole week, ordered so a client can group by day without re-sorting. */
    public function routine(): JsonResponse
    {
        $employee = $this->employee();

        $rows = ClassRoutine::with(['period', 'subject', 'classConfig.schoolClass', 'classConfig.section', 'classConfig.shift'])
            ->where('employee_id', $employee->id)
            ->get()
            ->sortBy([['day_of_week', 'asc'], fn ($r) => $r->period?->start_time])
            ->map(fn (ClassRoutine $r) => [
                'id' => $r->id,
                'day_of_week' => $r->day_of_week,
                'period' => $r->period?->name,
                'start_time' => $r->period?->start_time,
                'end_time' => $r->period?->end_time,
                'subject' => $r->subject?->name,
                'class' => $r->classConfig?->label(),
                'class_config_id' => $r->class_config_id,
                'room_no' => $r->room_no,
            ])
            ->values();

        return ApiResponse::success($rows, 'Routine retrieved.');
    }

    /**
     * The classes this person is responsible for, with the subjects they teach in each and whether
     * they are the class teacher.
     *
     * Built from **both** sources, not just `subject_teacher`. Being class teacher of a form you
     * teach no subject in is an ordinary arrangement — and reading only subject assignments left
     * such a class missing here while `attendance/pending` still asked for its register, so the
     * teacher home offered work for a class that did not appear in the list above it.
     */
    public function classes(): JsonResponse
    {
        $employee = $this->employee();

        $subjectsByClass = SubjectTeacher::with('subject')
            ->where('employee_id', $employee->id)
            ->get()
            ->groupBy('class_config_id');

        $classTeacherOf = ClassTeacherConfig::where('employee_id', $employee->id)
            ->pluck('class_config_id')
            ->flip();

        $classConfigIds = $this->classConfigIds($employee);

        if ($classConfigIds->isEmpty()) {
            return ApiResponse::success([], 'Classes retrieved.');
        }

        $configs = ClassConfig::with(['schoolClass', 'section', 'shift'])
            ->whereIn('id', $classConfigIds)
            ->get()
            ->keyBy('id');

        $studentCounts = Enrollment::whereIn('class_config_id', $classConfigIds)
            ->current()
            ->selectRaw('class_config_id, count(*) as total')
            ->groupBy('class_config_id')
            ->pluck('total', 'class_config_id');

        $rows = $classConfigIds
            ->map(fn (int $id) => [
                'class_config_id' => $id,
                'class' => $configs->get($id)?->label(),
                'is_class_teacher' => $classTeacherOf->has($id),
                'subjects' => $subjectsByClass->get($id, collect())
                    ->map(fn (SubjectTeacher $st) => ['id' => $st->subject_id, 'name' => $st->subject?->name])
                    ->values(),
                'student_count' => (int) $studentCounts->get($id, 0),
            ])
            ->values();

        return ApiResponse::success($rows, 'Classes retrieved.');
    }

    /**
     * Registers this person still owes today.
     *
     * Only classes they are the class teacher of: taking the register is a class-teacher duty, not
     * something every subject teacher does. A holiday returns nothing rather than a list of
     * outstanding work nobody is expected to do.
     */
    public function pendingAttendance(): JsonResponse
    {
        $employee = $this->employee();
        $today = now()->toDateString();

        if (Holiday::where('date', $today)->where('status', true)->exists()) {
            return ApiResponse::success([], 'Today is a holiday.');
        }

        $classConfigIds = ClassTeacherConfig::where('employee_id', $employee->id)->pluck('class_config_id');

        $enrolled = Enrollment::whereIn('class_config_id', $classConfigIds)
            ->current()
            ->selectRaw('class_config_id, count(*) as total')
            ->groupBy('class_config_id')
            ->pluck('total', 'class_config_id');

        $marked = StudentAttendance::whereIn('class_config_id', $classConfigIds)
            ->where('date', $today)
            ->selectRaw('class_config_id, count(distinct student_id) as total')
            ->groupBy('class_config_id')
            ->pluck('total', 'class_config_id');

        $rows = $enrolled
            ->map(fn (int $total, $classConfigId) => [
                'class_config_id' => (int) $classConfigId,
                'enrolled' => $total,
                'marked' => (int) $marked->get($classConfigId, 0),
                'remaining' => $total - (int) $marked->get($classConfigId, 0),
            ])
            ->filter(fn (array $row) => $row['remaining'] > 0)
            ->values();

        return ApiResponse::success($rows, 'Pending attendance retrieved.');
    }

    /**
     * The exam/subject combinations this person may enter marks for, and how far along each is.
     *
     * Derived from `subject_teacher` intersected with the configured mark components, so a subject
     * with no components yet simply does not appear — there is nothing to enter.
     */
    public function markEntry(): JsonResponse
    {
        $employee = $this->employee();

        $assignments = SubjectTeacher::where('employee_id', $employee->id)
            ->get(['subject_id', 'class_config_id']);

        if ($assignments->isEmpty()) {
            return ApiResponse::success([], 'No subjects assigned.');
        }

        // label() only includes the parts whose relations are loaded, so all three come along.
        $configs = MarkConfig::with([
            'exam:id,name', 'subject:id,name',
            'classConfig.schoolClass', 'classConfig.section', 'classConfig.shift',
        ])
            ->where('status', true)
            ->whereIn('subject_id', $assignments->pluck('subject_id')->unique())
            ->whereIn('class_config_id', $assignments->pluck('class_config_id')->unique())
            ->get()
            // A teacher may teach subject X in class A only; the two whereIn clauses above are a
            // superset, so pair them back up exactly.
            ->filter(fn (MarkConfig $c) => $assignments->contains(
                fn ($a) => $a->subject_id === $c->subject_id && $a->class_config_id === $c->class_config_id
            ));

        $rows = $configs
            ->groupBy(fn (MarkConfig $c) => $c->exam_id.':'.$c->class_config_id.':'.$c->subject_id)
            ->map(function (Collection $group) {
                $first = $group->first();

                return [
                    'exam_id' => $first->exam_id,
                    'exam' => $first->exam?->name,
                    'class_config_id' => $first->class_config_id,
                    'class' => $first->classConfig?->label(),
                    'subject_id' => $first->subject_id,
                    'subject' => $first->subject?->name,
                    'components' => $group->count(),
                ];
            })
            ->values();

        return ApiResponse::success($rows, 'Mark entry list retrieved.');
    }

    /** Class configs this person is connected to, whether by subject or as class teacher. */
    private function classConfigIds(Employee $employee): Collection
    {
        return SubjectTeacher::where('employee_id', $employee->id)->pluck('class_config_id')
            ->merge(ClassTeacherConfig::where('employee_id', $employee->id)->pluck('class_config_id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    /** `class_routines.day_of_week` is 0=Sunday..6=Saturday, i.e. PHP's date('w'). */
    private function today(): int
    {
        return (int) now()->format('w');
    }
}
