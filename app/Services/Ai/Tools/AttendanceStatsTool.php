<?php

namespace App\Services\Ai\Tools;

use App\Models\Attendance\EmployeeAttendance;
use App\Models\Attendance\StudentAttendance;
use Illuminate\Support\Carbon;

class AttendanceStatsTool implements AssistantTool
{
    public function name(): string
    {
        return 'attendance_stats';
    }

    public function description(): string
    {
        return 'Attendance rates for a date range: present, absent, late and leave counts for '
            .'students and staff, optionally for one class. Call this for questions about turnout, '
            .'absenteeism, or how attendance is trending. Returns rates, never who was absent.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'from' => ['type' => 'string', 'description' => 'Start date, YYYY-MM-DD. Defaults to the start of this month.'],
                'to' => ['type' => 'string', 'description' => 'End date, YYYY-MM-DD. Defaults to today.'],
                'class_name' => ['type' => 'string', 'description' => 'Restrict students to one class, e.g. "Six".'],
            ],
        ];
    }

    public function run(array $input): array
    {
        $from = $this->date($input['from'] ?? null, now()->startOfMonth());
        $to = $this->date($input['to'] ?? null, now());

        $students = StudentAttendance::with('classConfig.schoolClass')
            ->whereBetween('date', [$from, $to])
            ->get();

        if (filled($input['class_name'] ?? null)) {
            $needle = mb_strtolower($input['class_name']);
            $students = $students->filter(
                fn (StudentAttendance $a) => mb_strtolower((string) $a->classConfig?->schoolClass?->name) === $needle
            );
        }

        return [
            'from' => $from,
            'to' => $to,
            'class' => $input['class_name'] ?? 'all',
            'students' => $this->summarise($students->groupBy('status')->map->count()->all(), $students->count()),
            'staff' => $this->summarise(
                EmployeeAttendance::whereBetween('date', [$from, $to])->get()->groupBy('status')->map->count()->all(),
                EmployeeAttendance::whereBetween('date', [$from, $to])->count(),
            ),
        ];
    }

    /**
     * Present-rate over days that were actually marked, with leave excluded from
     * the denominator — the same convention AttendanceMarkCalculator and the
     * guardian portal use, so three surfaces can't disagree about one month.
     *
     * @param  array<string, int>  $counts
     * @return array<string, mixed>
     */
    private function summarise(array $counts, int $total): array
    {
        $present = ($counts['present'] ?? 0) + ($counts['late'] ?? 0);
        $counted = $total - ($counts['leave'] ?? 0);

        return [
            'marked_records' => $total,
            'present' => $counts['present'] ?? 0,
            'late' => $counts['late'] ?? 0,
            'absent' => $counts['absent'] ?? 0,
            'leave' => $counts['leave'] ?? 0,
            'attendance_rate_percent' => $counted > 0 ? round($present / $counted * 100, 1) : null,
        ];
    }

    private function date(?string $value, Carbon $default): string
    {
        try {
            return filled($value) ? Carbon::parse($value)->toDateString() : $default->toDateString();
        } catch (\Throwable) {
            return $default->toDateString();
        }
    }
}
