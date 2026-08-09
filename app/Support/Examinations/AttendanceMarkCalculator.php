<?php

namespace App\Support\Examinations;

use App\Models\Attendance\StudentAttendance;
use App\Models\Examinations\Mark;
use App\Models\Examinations\MarkConfig;
use App\Models\Students\Enrollment;
use Illuminate\Support\Facades\DB;

/**
 * Fills in the marks for an attendance-sourced component: each student scores
 * (days present / days recorded) x the component's total marks, over the window
 * configured on the mark_config.
 *
 * Late counts as present — a late arrival is attendance, and penalising it here would
 * double-punish a student the attendance register already flags. Excused leave is
 * excluded from the denominator rather than counted as an absence, so an approved
 * absence cannot cost marks.
 *
 * Recomputable: running it again overwrites the previous figures, so extending the
 * window or fixing a wrongly-marked day simply re-derives the component.
 */
class AttendanceMarkCalculator
{
    /** Statuses that earn credit. */
    private const PRESENT = ['present', 'late'];

    /** Statuses excluded from the denominator entirely. */
    private const NEUTRAL = ['leave'];

    /**
     * @return array{students: int, skipped_no_attendance: int}
     */
    public function compute(MarkConfig $config): array
    {
        abort_unless(
            $config->isAttendanceSourced(),
            422,
            'This component is entered manually — only attendance components can be computed.',
        );
        abort_if(
            $config->attendance_from === null || $config->attendance_to === null,
            422,
            'Set the attendance period on this component before computing it.',
        );

        $from = $config->attendance_from->toDateString();
        $to = $config->attendance_to->toDateString();

        $enrollments = Enrollment::where('class_config_id', $config->class_config_id)
            ->when($config->group_id, fn ($q) => $q->where('group_id', $config->group_id))
            ->current()
            ->get(['id', 'student_id']);

        $attendance = StudentAttendance::whereIn('student_id', $enrollments->pluck('student_id'))
            ->whereBetween('date', [$from, $to])
            ->get(['student_id', 'status'])
            ->groupBy('student_id');

        $total = round((float) $config->total_marks, 2);
        $counted = 0;
        $skipped = 0;

        DB::transaction(function () use ($enrollments, $attendance, $config, $total, &$counted, &$skipped) {
            foreach ($enrollments as $enrollment) {
                $records = $attendance->get($enrollment->student_id);

                // No register for this student in the window: leave the component blank
                // rather than scoring a zero nobody earned.
                if ($records === null || $records->isEmpty()) {
                    $skipped++;

                    continue;
                }

                $considered = $records->reject(fn ($r) => in_array($r->status, self::NEUTRAL, true));

                if ($considered->isEmpty()) {
                    $skipped++;

                    continue;
                }

                $present = $considered->filter(fn ($r) => in_array($r->status, self::PRESENT, true))->count();
                $obtained = round(($present / $considered->count()) * $total, 2);

                Mark::updateOrCreate(
                    ['student_id' => $enrollment->student_id, 'mark_config_id' => $config->id],
                    [
                        'branch_id' => $config->branch_id,
                        'enrollment_id' => $enrollment->id,
                        'exam_id' => $config->exam_id,
                        'obtained' => $obtained,
                        'is_absent' => false,
                    ],
                );
                $counted++;
            }
        });

        return ['students' => $counted, 'skipped_no_attendance' => $skipped];
    }
}
