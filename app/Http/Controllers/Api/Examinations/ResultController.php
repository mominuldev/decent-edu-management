<?php

namespace App\Http\Controllers\Api\Examinations;

use App\Http\Controllers\Controller;
use App\Models\Academic\ClassConfig;
use App\Models\AuditLog;
use App\Models\Examinations\StudentExamResult;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use App\Support\Examinations\ResultProcessor;
use App\Support\Reporting\Definitions\FailListReport;
use App\Support\Reporting\Definitions\MarksheetReport;
use App\Support\Reporting\Definitions\MeritListReport;
use App\Support\Reporting\Definitions\TabulationSheetReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Validate, delegate, respond. The pipeline itself lives in
 * {@see ResultProcessor}:
 *
 *  1. General process — sums each subject's mark_config components into a per-subject grade for
 *     one exam, from raw `marks`.
 *  2. Final process   — combines the exams feeding a target exam, either at equal weight or by
 *     configured contribution (docs/10 open question #7).
 *  3. Merit process   — rolls per-subject results into a per-student GPA and class/section
 *     positions.
 *
 * This class held all three plus two weighting strategies in 461 lines, which made the most
 * consequential arithmetic in the product testable only over HTTP.
 */
class ResultController extends Controller
{
    public function __construct(private readonly ResultProcessor $processor) {}

    public function generalProcess(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $this->processRules($request, $branchId);
        $classConfig = ClassConfig::findOrFail($data['class_config_id']);

        $processed = $this->processor->general($classConfig, $data['exam_id'], $data['group_id'] ?? null);

        $this->logResultAction($branchId, 'general_process', $data + ['subject_results_processed' => $processed]);

        return ApiResponse::success(['subject_results_processed' => $processed], 'General process completed.');
    }

    public function finalProcess(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $this->processRules($request, $branchId);
        $classConfig = ClassConfig::findOrFail($data['class_config_id']);

        $processed = $this->processor->final($classConfig, $data['exam_id'], $data['group_id'] ?? null);

        $this->logResultAction($branchId, 'final_process', $data + ['subject_results_processed' => $processed]);

        return ApiResponse::success(['subject_results_processed' => $processed], 'Final process completed.');
    }

    public function meritProcess(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate([
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('branch_id', $branchId)],
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')->where('branch_id', $branchId)],
        ]);

        $processed = $this->processor->merit($data['class_id'], $data['exam_id']);

        $this->logResultAction($branchId, 'merit_process', $data + ['students_processed' => $processed]);

        return ApiResponse::success(['students_processed' => $processed], 'Merit process completed.');
    }

    /** Shared shape of the two per-class processing endpoints. */
    private function processRules(Request $request, int $branchId): array
    {
        return $request->validate([
            'class_config_id' => ['required', 'integer', Rule::exists('class_configs', 'id')->where('branch_id', $branchId)],
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')->where('branch_id', $branchId)],
            'group_id' => ['nullable', 'integer'],
        ]);
    }

    /** One summary row per batch action, not one per StudentExamResult (doc 08 K5: hundreds of rows/run). */
    private function logResultAction(int $branchId, string $action, array $context): void
    {
        AuditLog::create([
            'branch_id' => $branchId,
            'user_id' => auth()->id(),
            'auditable_type' => StudentExamResult::class,
            'auditable_id' => 0,
            'action' => $action,
            'changes' => $context,
        ]);
    }

    /** Per-student, per-subject breakdown for one class_config x exam — the printable marksheet. */
    public function marksheet(Request $request): JsonResponse
    {
        $definition = app(MarksheetReport::class);
        $data = $definition->data($request->validate($definition->rules()));

        return ApiResponse::success($data['rows'], 'Marksheet retrieved.');
    }

    /** Subject x student matrix for one class_config x exam. */
    public function tabulationSheet(Request $request): JsonResponse
    {
        $definition = app(TabulationSheetReport::class);
        $data = $definition->data($request->validate($definition->rules()));

        return ApiResponse::success(['subjects' => $data['subjects'], 'rows' => $data['rows']], 'Tabulation sheet retrieved.');
    }

    public function meritList(Request $request): JsonResponse
    {
        $definition = app(MeritListReport::class);
        $data = $definition->data($request->validate($definition->rules()));

        return ApiResponse::success($data['rows'], 'Merit list retrieved.');
    }

    public function failList(Request $request): JsonResponse
    {
        $definition = app(FailListReport::class);
        $data = $definition->data($request->validate($definition->rules()));

        return ApiResponse::success($data['rows'], 'Fail list retrieved.');
    }
}
