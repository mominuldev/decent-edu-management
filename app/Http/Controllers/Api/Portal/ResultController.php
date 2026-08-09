<?php

namespace App\Http\Controllers\Api\Portal;

use App\Http\Controllers\Controller;
use App\Models\Examinations\StudentExamResult;
use App\Models\Examinations\StudentExamSummary;
use App\Support\ApiResponse;
use App\Support\PortalContext;
use Illuminate\Http\JsonResponse;

/**
 * Published results only.
 *
 * "Published" has one meaning in this system already — a processed StudentExamSummary row, which
 * is exactly what the public result-lookup screen keys off. Marks that a teacher has entered but
 * nobody has processed are therefore invisible here, which is the intent: a guardian must not see
 * a grade before the exam controller has released it.
 */
class ResultController extends Controller
{
    public function index(): JsonResponse
    {
        $studentId = app(PortalContext::class)->studentId();

        $summaries = StudentExamSummary::with(['exam:id,name,name_bn', 'classConfig.schoolClass', 'classConfig.section'])
            ->where('student_id', $studentId)
            ->whereNotNull('processed_at')
            ->orderByDesc('processed_at')
            ->get();

        return ApiResponse::success(
            $summaries->map(fn (StudentExamSummary $s) => [
                'exam_id' => $s->exam_id,
                'exam_name' => $s->exam?->name,
                'class_label' => $s->classConfig?->label(),
                'total_marks' => (float) $s->total_marks,
                'total_obtained' => (float) $s->total_obtained,
                'gpa' => (float) $s->gpa,
                'is_pass' => $s->is_pass,
                'failed_subjects_count' => $s->failed_subjects_count,
                'class_position' => $s->class_position,
                'section_position' => $s->section_position,
                'published_at' => $s->processed_at?->toIso8601String(),
            ])->values(),
            'Results retrieved.',
        );
    }

    /** Subject-level marksheet for one published exam. */
    public function show(int $examId): JsonResponse
    {
        $studentId = app(PortalContext::class)->studentId();

        $summary = StudentExamSummary::with('exam:id,name,name_bn')
            ->where('student_id', $studentId)
            ->where('exam_id', $examId)
            ->whereNotNull('processed_at')
            ->first();

        if (! $summary) {
            return ApiResponse::error('This result has not been published yet.', 'NOT_FOUND', 404);
        }

        $rows = StudentExamResult::with(['subject:id,name,name_bn', 'grade:id,name,grade_point'])
            ->where('student_id', $studentId)
            ->where('exam_id', $examId)
            ->get();

        return ApiResponse::success([
            'exam_name' => $summary->exam?->name,
            'gpa' => (float) $summary->gpa,
            'is_pass' => $summary->is_pass,
            'total_marks' => (float) $summary->total_marks,
            'total_obtained' => (float) $summary->total_obtained,
            'class_position' => $summary->class_position,
            'subjects' => $rows->map(fn (StudentExamResult $r) => [
                'subject' => $r->subject?->name,
                'total_marks' => (float) $r->total_marks,
                'obtained_marks' => (float) $r->obtained_marks,
                'grade' => $r->grade?->name,
                'grade_point' => (float) $r->grade_point,
                'is_pass' => $r->is_pass,
                'is_absent' => $r->is_absent,
            ])->values(),
        ], 'Result retrieved.');
    }
}
