<?php

namespace App\Http\Controllers\Api\Examinations;

use App\Http\Controllers\Controller;
use App\Models\Academic\Subject;
use App\Models\Examinations\MarkConfig;
use App\Models\Examinations\ShortCode;
use App\Models\Examinations\StudentExamResult;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Per class_config x group x exam: which subjects use which mark components
 * (short codes), and each component's total/pass mark.
 */
class MarkConfigController extends Controller
{
    /** Subjects + short codes available for building the form. */
    public function options(): JsonResponse
    {
        return ApiResponse::success([
            'subjects' => Subject::where('status', true)->orderBy('serial')->get(['id', 'name']),
            'short_codes' => ShortCode::where('status', true)->orderBy('serial')->get(['id', 'name']),
        ], 'Options retrieved.');
    }

    public function index(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate([
            'class_config_id' => ['required', 'integer', Rule::exists('class_configs', 'id')->where('branch_id', $branchId)],
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')->where('branch_id', $branchId)],
            'group_id' => ['nullable', 'integer'],
        ]);

        $rows = MarkConfig::with(['subject', 'shortCode'])
            ->where('class_config_id', $data['class_config_id'])
            ->where('exam_id', $data['exam_id'])
            ->where('group_id', $data['group_id'] ?? null)
            ->orderBy('subject_id')->orderBy('serial')
            ->get()
            ->map(fn (MarkConfig $m) => $this->transform($m));

        return ApiResponse::success($rows, 'Mark configs retrieved.');
    }

    /** Bulk save the components for one class_config x exam (x group). */
    public function save(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate([
            'class_config_id' => ['required', 'integer', Rule::exists('class_configs', 'id')->where('branch_id', $branchId)],
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')->where('branch_id', $branchId)],
            'group_id' => ['nullable', 'integer', Rule::exists('groups', 'id')->where('branch_id', $branchId)],
            'items' => ['required', 'array', 'min:1'],
            'items.*.subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->where('branch_id', $branchId)],
            'items.*.short_code_id' => ['required', 'integer', Rule::exists('short_codes', 'id')->where('branch_id', $branchId)],
            'items.*.total_marks' => ['required', 'numeric', 'min:1'],
            'items.*.pass_mark' => ['required', 'numeric', 'min:0', 'lte:items.*.total_marks'],
            'items.*.acceptance' => ['nullable', 'numeric', 'min:0'],
            'items.*.sc_merge' => ['sometimes', 'boolean'],
        ]);

        $userId = auth()->id();
        $saved = collect($data['items'])->map(function (array $item) use ($data, $userId) {
            return MarkConfig::updateOrCreate(
                [
                    'class_config_id' => $data['class_config_id'],
                    'group_id' => $data['group_id'] ?? null,
                    'exam_id' => $data['exam_id'],
                    'subject_id' => $item['subject_id'],
                    'short_code_id' => $item['short_code_id'],
                ],
                [
                    'total_marks' => $item['total_marks'],
                    'pass_mark' => $item['pass_mark'],
                    'acceptance' => $item['acceptance'] ?? null,
                    'sc_merge' => $item['sc_merge'] ?? false,
                    'updated_by' => $userId,
                    'created_by' => $userId,
                ],
            );
        });

        return ApiResponse::success(
            $saved->each->load(['subject', 'shortCode'])->map(fn (MarkConfig $m) => $this->transform($m)),
            'Mark configuration saved.',
        );
    }

    /**
     * Retarget one component across a whole exam — rename it (swap its short code) and/or
     * change its marks, in every subject of every class at once. Without this, a mid-term
     * structure change is hundreds of manual edits.
     *
     * Nothing is all-or-nothing: rows that cannot safely change are skipped with a reason
     * and reported back, so the caller can see exactly what was left alone.
     */
    public function bulkUpdate(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate([
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')->where('branch_id', $branchId)],
            'short_code_id' => ['required', 'integer', Rule::exists('short_codes', 'id')->where('branch_id', $branchId)],
            'class_config_ids' => ['nullable', 'array'],
            'class_config_ids.*' => ['integer', Rule::exists('class_configs', 'id')->where('branch_id', $branchId)],
            'new_short_code_id' => ['nullable', 'integer', Rule::exists('short_codes', 'id')->where('branch_id', $branchId)],
            'total_marks' => ['nullable', 'numeric', 'min:1'],
            'pass_mark' => ['nullable', 'numeric', 'min:0'],
        ]);

        $changes = collect($data)->only(['new_short_code_id', 'total_marks', 'pass_mark'])->filter(fn ($v) => $v !== null);
        abort_if($changes->isEmpty(), 422, 'Nothing to change — set a new label, total marks or pass mark.');

        $configs = MarkConfig::with(['subject', 'shortCode', 'classConfig'])
            ->where('exam_id', $data['exam_id'])
            ->where('short_code_id', $data['short_code_id'])
            ->when(! empty($data['class_config_ids']), fn ($q) => $q->whereIn('class_config_id', $data['class_config_ids']))
            ->get();

        abort_if($configs->isEmpty(), 422, 'No components match that exam and label.');

        // Classes whose results are already processed are off-limits: rewriting the marks
        // behind a published result would silently invalidate it.
        $lockedClassConfigs = StudentExamResult::where('exam_id', $data['exam_id'])
            ->distinct()->pluck('class_config_id')->flip();

        $updated = 0;
        $skipped = [];

        DB::transaction(function () use ($configs, $data, $lockedClassConfigs, &$updated, &$skipped) {
            foreach ($configs as $config) {
                $label = ($config->classConfig?->label() ?? 'Class').' · '.($config->subject?->name ?? 'Subject');

                if ($lockedClassConfigs->has($config->class_config_id)) {
                    $skipped[] = ['id' => $config->id, 'where' => $label, 'reason' => 'Results already processed for this class.'];

                    continue;
                }

                $newShortCode = $data['new_short_code_id'] ?? $config->short_code_id;
                $total = $data['total_marks'] ?? (float) $config->total_marks;
                $pass = $data['pass_mark'] ?? (float) $config->pass_mark;

                if ($pass > $total) {
                    $skipped[] = ['id' => $config->id, 'where' => $label, 'reason' => "Pass mark {$pass} exceeds total {$total}."];

                    continue;
                }

                // Renaming into a label the same subject already uses would break the
                // (class, group, exam, subject, short_code) unique key.
                $clash = $newShortCode !== $config->short_code_id && MarkConfig::where([
                    'class_config_id' => $config->class_config_id,
                    'group_id' => $config->group_id,
                    'exam_id' => $config->exam_id,
                    'subject_id' => $config->subject_id,
                    'short_code_id' => $newShortCode,
                ])->exists();

                if ($clash) {
                    $skipped[] = ['id' => $config->id, 'where' => $label, 'reason' => 'That label is already used by this subject.'];

                    continue;
                }

                $config->update([
                    'short_code_id' => $newShortCode,
                    'total_marks' => $total,
                    'pass_mark' => $pass,
                    'updated_by' => auth()->id(),
                ]);
                $updated++;
            }
        });

        return ApiResponse::success(
            ['updated' => $updated, 'skipped' => $skipped],
            $skipped === []
                ? "{$updated} component(s) updated."
                : "{$updated} component(s) updated, ".count($skipped).' skipped.',
        );
    }

    public function destroy(int $id): JsonResponse
    {
        MarkConfig::findOrFail($id)->delete();

        return ApiResponse::success(null, 'Deleted.');
    }

    private function transform(MarkConfig $m): array
    {
        return [
            'id' => $m->id,
            'class_config_id' => $m->class_config_id,
            'group_id' => $m->group_id,
            'exam_id' => $m->exam_id,
            'subject_id' => $m->subject_id,
            'subject_name' => $m->subject?->name,
            'short_code_id' => $m->short_code_id,
            'short_code_name' => $m->shortCode?->name,
            'total_marks' => $m->total_marks,
            'pass_mark' => $m->pass_mark,
            'acceptance' => $m->acceptance,
            'sc_merge' => $m->sc_merge,
            'source' => $m->source,
            'attendance_from' => $m->attendance_from?->toDateString(),
            'attendance_to' => $m->attendance_to?->toDateString(),
            'status' => $m->status,
        ];
    }
}
