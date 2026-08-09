<?php

namespace App\Http\Controllers\Api\Examinations;

use App\Http\Controllers\Controller;
use App\Models\Examinations\MarkConfig;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use App\Support\Examinations\AttendanceMarkCalculator;
use App\Support\Examinations\ExamWizard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * One-step exam setup: the exam plus every mark component across the selected classes,
 * with an optional exam fee and an optional attendance-derived component.
 */
class ExamWizardController extends Controller
{
    /** Review step: what would be created, without writing anything. */
    public function preview(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate($this->rules($branchId, forPreview: true));

        return ApiResponse::success(
            (new ExamWizard($branchId))->preview($data),
            'Preview generated.',
        );
    }

    public function store(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate($this->rules($branchId));

        $result = (new ExamWizard($branchId))->create($data, auth()->id());

        $message = "Exam created with {$result['components_created']} component(s).";
        if ($result['fees_created'] > 0) {
            $message .= " {$result['fees_created']} student(s) billed.";
        }

        return ApiResponse::success([
            'exam_id' => $result['exam']->id,
            'name' => $result['exam']->name,
            'components_created' => $result['components_created'],
            'fees_created' => $result['fees_created'],
        ], $message, status: 201);
    }

    /** Fill in an attendance component's marks from the attendance register. */
    public function computeAttendance(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate([
            'mark_config_id' => ['required', 'integer', Rule::exists('mark_configs', 'id')->where('branch_id', $branchId)],
        ]);

        $config = MarkConfig::findOrFail($data['mark_config_id']);
        $result = (new AttendanceMarkCalculator)->compute($config);

        $message = "Attendance marks computed for {$result['students']} student(s).";
        if ($result['skipped_no_attendance'] > 0) {
            $message .= " {$result['skipped_no_attendance']} left blank — no attendance recorded in that period.";
        }

        return ApiResponse::success($result, $message);
    }

    private function rules(int $branchId, bool $forPreview = false): array
    {
        $inBranch = fn (string $table) => Rule::exists($table, 'id')->where('branch_id', $branchId);

        $rules = [
            'class_config_ids' => ['required', 'array', 'min:1'],
            'class_config_ids.*' => ['integer', $inBranch('class_configs')],
            'subject_ids' => ['required', 'array', 'min:1'],
            'subject_ids.*' => ['integer', $inBranch('subjects')],
            'group_id' => ['nullable', 'integer', $inBranch('groups')],
            'short_code_id' => ['required', 'integer', $inBranch('short_codes')],
            'total_marks' => ['required', 'numeric', 'min:1'],
            'pass_mark' => ['required', 'numeric', 'min:0', 'lte:total_marks'],

            // Optional: one auto-computed attendance component per class.
            'attendance' => ['nullable', 'array'],
            'attendance.short_code_id' => ['required_with:attendance', 'integer', $inBranch('short_codes')],
            'attendance.subject_id' => ['nullable', 'integer', $inBranch('subjects')],
            'attendance.total_marks' => ['required_with:attendance', 'numeric', 'min:1'],
            'attendance.from' => ['required_with:attendance', 'date'],
            'attendance.to' => ['required_with:attendance', 'date', 'after_or_equal:attendance.from'],

            // Optional: bill every enrolled student in scope.
            'fee' => ['nullable', 'array'],
            'fee.amount' => ['required_with:fee', 'numeric', 'min:0.01'],
            'fee.due_date' => ['required_with:fee', 'date'],
            'fee.academic_year_id' => ['required_with:fee', 'integer', $inBranch('academic_years')],
        ];

        if (! $forPreview) {
            $rules['name'] = [
                'required', 'string', 'max:150',
                Rule::unique('exams', 'name')->where(fn ($q) => $q->where('branch_id', $branchId)),
            ];
            $rules['name_bn'] = ['nullable', 'string', 'max:150'];
            $rules['type'] = ['required', Rule::in(['weekly', 'monthly', 'final', 'grand_final'])];
        }

        return $rules;
    }
}
