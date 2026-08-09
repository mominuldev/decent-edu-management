<?php

namespace App\Http\Controllers\Api\Examinations;

use App\Http\Controllers\Controller;
use App\Models\Examinations\ExamContributionGroup;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * How earlier exams feed into a combined one. Each group pools its exams and claims a
 * share of the final subject mark; the unclaimed remainder stays with the combined exam's
 * own papers. Replaces the previous fixed equal-weight average.
 */
class ContributionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate([
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')->where('branch_id', $branchId)],
        ]);

        $groups = ExamContributionGroup::with('exams:id,name')
            ->where('exam_id', $data['exam_id'])
            ->orderBy('serial')->orderBy('id')
            ->get();

        $claimed = round((float) $groups->sum('weight_percent'), 2);

        return ApiResponse::success([
            'groups' => $groups->map(fn (ExamContributionGroup $g) => [
                'id' => $g->id,
                'label' => $g->label,
                'weight_percent' => (float) $g->weight_percent,
                'exams' => $g->exams->map(fn ($e) => ['id' => $e->id, 'name' => $e->name])->values(),
            ])->values(),
            'claimed_percent' => $claimed,
            'own_percent' => round(100 - $claimed, 2),
        ], 'Contribution retrieved.');
    }

    /**
     * Replace the whole contribution set for an exam in one call — the UI edits it as a
     * single object, and a partial save could leave the weights not summing correctly.
     */
    public function save(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $inBranch = fn (string $t) => Rule::exists($t, 'id')->where('branch_id', $branchId);

        $data = $request->validate([
            'exam_id' => ['required', 'integer', $inBranch('exams')],
            'groups' => ['present', 'array'],
            'groups.*.label' => ['required', 'string', 'max:150'],
            'groups.*.weight_percent' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'groups.*.exam_ids' => ['required', 'array', 'min:1'],
            'groups.*.exam_ids.*' => ['integer', $inBranch('exams')],
        ]);

        $totalWeight = round(collect($data['groups'])->sum('weight_percent'), 2);
        abort_if($totalWeight > 100, 422, "Group weights total {$totalWeight}% — they cannot exceed 100%.");

        // A combined exam contributing to itself would feed its own output back in.
        foreach ($data['groups'] as $group) {
            abort_if(
                in_array($data['exam_id'], $group['exam_ids'], true),
                422,
                'An exam cannot contribute to itself.',
            );
        }

        DB::transaction(function () use ($data, $branchId) {
            ExamContributionGroup::where('exam_id', $data['exam_id'])->delete();

            foreach ($data['groups'] as $index => $group) {
                $created = ExamContributionGroup::create([
                    'branch_id' => $branchId,
                    'exam_id' => $data['exam_id'],
                    'label' => $group['label'],
                    'weight_percent' => $group['weight_percent'],
                    'serial' => $index,
                    'created_by' => auth()->id(),
                ]);

                $created->exams()->sync(array_unique($group['exam_ids']));
            }
        });

        return $this->index($request);
    }
}
