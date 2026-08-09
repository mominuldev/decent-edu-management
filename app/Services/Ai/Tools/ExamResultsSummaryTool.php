<?php

namespace App\Services\Ai\Tools;

use App\Models\Examinations\Exam;
use App\Models\Examinations\StudentExamSummary;

class ExamResultsSummaryTool implements AssistantTool
{
    public function name(): string
    {
        return 'exam_results_summary';
    }

    public function description(): string
    {
        return 'Published exam results for this branch: pass rate, average GPA and how many '
            .'students were processed, per exam and optionally per class. Call this for questions '
            .'about how an exam went or how a class performed. Returns aggregates, never a student\'s marks.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'exam_name' => ['type' => 'string', 'description' => 'Exam name, e.g. "Half Yearly". Omit to summarise every processed exam.'],
                'class_name' => ['type' => 'string', 'description' => 'Restrict to one class, e.g. "Six".'],
            ],
        ];
    }

    public function run(array $input): array
    {
        $exam = filled($input['exam_name'] ?? null)
            ? Exam::where('name', 'like', '%'.$input['exam_name'].'%')->first()
            : null;

        if (filled($input['exam_name'] ?? null) && ! $exam) {
            return ['error' => 'No exam named "'.$input['exam_name'].'" exists in this branch.'];
        }

        $summaries = StudentExamSummary::with(['exam:id,name', 'classConfig.schoolClass'])
            ->whereNotNull('processed_at')
            ->when($exam, fn ($q) => $q->where('exam_id', $exam->id))
            ->get();

        if (filled($input['class_name'] ?? null)) {
            $needle = mb_strtolower($input['class_name']);
            $summaries = $summaries->filter(
                fn (StudentExamSummary $s) => mb_strtolower((string) $s->classConfig?->schoolClass?->name) === $needle
            );
        }

        if ($summaries->isEmpty()) {
            return ['processed_results' => 0, 'note' => 'No results have been processed for that selection yet.'];
        }

        return [
            'exams' => $summaries->groupBy(fn (StudentExamSummary $s) => $s->exam?->name ?? 'Unknown')
                ->map(fn ($group) => [
                    'students_processed' => $group->count(),
                    'passed' => $group->where('is_pass', true)->count(),
                    'pass_rate_percent' => round($group->where('is_pass', true)->count() / $group->count() * 100, 1),
                    'average_gpa' => round((float) $group->avg('gpa'), 2),
                    'highest_gpa' => round((float) $group->max('gpa'), 2),
                ])->all(),
        ];
    }
}
