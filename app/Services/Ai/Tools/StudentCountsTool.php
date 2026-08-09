<?php

namespace App\Services\Ai\Tools;

use App\Models\Academic\AcademicYear;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;

class StudentCountsTool implements AssistantTool
{
    public function name(): string
    {
        return 'student_counts';
    }

    public function description(): string
    {
        return 'How many students this branch has, optionally broken down by class. '
            .'Call this for questions about enrolment size, roll strength, or how many '
            .'students are in a particular class. Returns counts only, never names.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'class_name' => [
                    'type' => 'string',
                    'description' => 'Restrict to one class, e.g. "Six". Omit for the whole branch.',
                ],
                'academic_year' => [
                    'type' => 'string',
                    'description' => 'Academic year name, e.g. "2026". Omit for the current year.',
                ],
            ],
        ];
    }

    public function run(array $input): array
    {
        $year = filled($input['academic_year'] ?? null)
            ? AcademicYear::where('name', $input['academic_year'])->first()
            : AcademicYear::where('is_current', true)->first();

        $enrollments = Enrollment::with(['classConfig.schoolClass', 'classConfig.section'])
            ->where('is_current', true)
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
            ->get();

        if (filled($input['class_name'] ?? null)) {
            $needle = mb_strtolower($input['class_name']);
            $enrollments = $enrollments->filter(
                fn (Enrollment $e) => mb_strtolower((string) $e->classConfig?->schoolClass?->name) === $needle
            );
        }

        $byClass = $enrollments
            ->groupBy(fn (Enrollment $e) => $e->classConfig?->schoolClass?->name ?? 'Unassigned')
            ->map->count()
            ->sortDesc();

        return [
            'academic_year' => $year?->name,
            'enrolled_students' => $enrollments->count(),
            'active_students_in_branch' => Student::where('status', 'active')->count(),
            'by_class' => $byClass->all(),
        ];
    }
}
