<?php

namespace App\Http\Controllers\Api\QuestionBank;

use App\Http\Controllers\Controller;
use App\Models\QuestionBank\Question;
use App\Models\QuestionBank\QuestionPaper;
use App\Models\QuestionBank\QuestionPaperItem;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Papers assembled from the bank. */
class QuestionPaperController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = QuestionPaper::with(['subject:id,name', 'exam:id,name'])->withCount('items');

        foreach (['subject_id', 'exam_id'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->query($filter));
            }
        }

        $papers = $query->orderByDesc('id')->get();

        return ApiResponse::success(
            $papers->map(fn (QuestionPaper $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'subject_name' => $p->subject?->name,
                'exam_name' => $p->exam?->name,
                'question_count' => $p->items_count,
                'total_marks' => (float) $p->total_marks,
                'duration_minutes' => $p->duration_minutes,
            ]),
            'Question papers retrieved.',
        );
    }

    public function store(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate($this->rules($branchId));

        $paper = QuestionPaper::create($data + ['branch_id' => $branchId, 'created_by' => auth()->id()]);

        return ApiResponse::success($this->detail($paper), 'Paper created.', status: 201);
    }

    public function show(int $id): JsonResponse
    {
        return ApiResponse::success($this->detail(QuestionPaper::findOrFail($id)), 'Paper retrieved.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $paper = QuestionPaper::findOrFail($id);
        $paper->update($request->validate($this->rules($branchId, partial: true)));

        return ApiResponse::success($this->detail($paper), 'Paper updated.');
    }

    public function destroy(int $id): JsonResponse
    {
        QuestionPaper::findOrFail($id)->delete();

        return ApiResponse::success(null, 'Paper removed.');
    }

    /**
     * Replace the paper's questions in one call — the assembler edits the whole list, and a
     * partial save could leave the printed total disagreeing with the questions on the page.
     */
    public function setItems(Request $request, int $id): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $paper = QuestionPaper::findOrFail($id);

        $data = $request->validate([
            'items' => ['present', 'array'],
            'items.*.question_id' => ['required', 'integer', Rule::exists('questions', 'id')->where('branch_id', $branchId)],
            'items.*.marks_override' => ['nullable', 'numeric', 'min:0.5'],
        ]);

        $ids = collect($data['items'])->pluck('question_id');
        abort_if($ids->duplicates()->isNotEmpty(), 422, 'The same question cannot appear on a paper twice.');

        DB::transaction(function () use ($paper, $data) {
            $paper->items()->delete();

            foreach ($data['items'] as $index => $item) {
                QuestionPaperItem::create([
                    'question_paper_id' => $paper->id,
                    'question_id' => $item['question_id'],
                    'serial' => $index,
                    'marks_override' => $item['marks_override'] ?? null,
                ]);
            }

            $paper->recalculateTotal();
        });

        return ApiResponse::success($this->detail($paper->fresh()), 'Paper questions saved.');
    }

    /**
     * Draw questions from the bank towards a marks target. Picks are shuffled within the
     * filters so two papers built from the same bank are not identical, and it stops as soon
     * as adding another question would overshoot the target.
     */
    public function autoFill(Request $request, int $id): JsonResponse
    {
        $paper = QuestionPaper::findOrFail($id);

        $data = $request->validate([
            'target_marks' => ['required', 'numeric', 'min:1'],
            'difficulty' => ['nullable', Rule::in(Question::DIFFICULTIES)],
            'types' => ['nullable', 'array'],
            'types.*' => [Rule::in(Question::TYPES)],
        ]);

        $pool = Question::where('subject_id', $paper->subject_id)
            ->where('status', true)
            ->when($paper->class_config_id === null, fn ($q) => $q)
            ->when($data['difficulty'] ?? null, fn ($q, $d) => $q->where('difficulty', $d))
            ->when($data['types'] ?? null, fn ($q, $t) => $q->whereIn('type', $t))
            ->inRandomOrder()
            ->get();

        abort_if($pool->isEmpty(), 422, 'No questions in the bank match those filters.');

        $picked = [];
        $total = 0.0;

        foreach ($pool as $question) {
            $marks = (float) $question->marks;
            if ($total + $marks > (float) $data['target_marks']) {
                continue;
            }
            $picked[] = $question->id;
            $total += $marks;
        }

        abort_if($picked === [], 422, 'Every matching question is worth more than the target on its own.');

        DB::transaction(function () use ($paper, $picked) {
            $paper->items()->delete();
            foreach ($picked as $index => $questionId) {
                QuestionPaperItem::create([
                    'question_paper_id' => $paper->id,
                    'question_id' => $questionId,
                    'serial' => $index,
                ]);
            }
            $paper->recalculateTotal();
        });

        return ApiResponse::success(
            $this->detail($paper->fresh()),
            count($picked).' question(s) selected, totalling '.round($total, 2).' marks.',
        );
    }

    private function rules(int $branchId, bool $partial = false): array
    {
        $req = $partial ? 'sometimes|required' : 'required';

        return [
            'subject_id' => [$partial ? 'sometimes' : 'required', 'integer', Rule::exists('subjects', 'id')->where('branch_id', $branchId)],
            'exam_id' => ['nullable', 'integer', Rule::exists('exams', 'id')->where('branch_id', $branchId)],
            'class_config_id' => ['nullable', 'integer', Rule::exists('class_configs', 'id')->where('branch_id', $branchId)],
            'title' => [$req, 'string', 'max:255'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'instructions' => ['nullable', 'string', 'max:2000'],
        ];
    }

    private function detail(QuestionPaper $paper): array
    {
        $paper->load(['items.question.subject:id,name', 'subject:id,name', 'exam:id,name']);

        return [
            'id' => $paper->id,
            'title' => $paper->title,
            'subject_id' => $paper->subject_id,
            'subject_name' => $paper->subject?->name,
            'exam_id' => $paper->exam_id,
            'exam_name' => $paper->exam?->name,
            'class_config_id' => $paper->class_config_id,
            'total_marks' => (float) $paper->total_marks,
            'duration_minutes' => $paper->duration_minutes,
            'instructions' => $paper->instructions,
            'items' => $paper->items->map(fn (QuestionPaperItem $i) => [
                'question_id' => $i->question_id,
                'serial' => $i->serial,
                'marks' => (float) ($i->marks_override ?? $i->question?->marks ?? 0),
                'type' => $i->question?->type,
                'body' => $i->question?->body,
                'options' => $i->question?->options ?? [],
            ])->values(),
        ];
    }
}
