<?php

namespace App\Http\Controllers\Api\QuestionBank;

use App\Http\Controllers\Controller;
use App\Models\QuestionBank\Question;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The reusable question library. */
class QuestionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Question::with(['subject:id,name', 'schoolClass:id,name']);

        if ($search = trim((string) $request->query('search'))) {
            $query->search($search);
        }
        foreach (['subject_id', 'class_id', 'type', 'difficulty'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->query($filter));
            }
        }

        $page = $query->orderByDesc('id')->paginate(min((int) $request->query('per_page', 25), 200));

        return ApiResponse::success(
            collect($page->items())->map(fn (Question $q) => $this->transform($q)),
            'Questions retrieved.',
            ['pagination' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ]],
        );
    }

    public function store(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate($this->rules($branchId));

        $this->assertOptionsValid($data);

        $question = Question::create($data + ['branch_id' => $branchId, 'created_by' => auth()->id()]);

        return ApiResponse::success($this->transform($question->fresh(['subject', 'schoolClass'])), 'Question added.', status: 201);
    }

    public function show(int $id): JsonResponse
    {
        $question = Question::with(['subject:id,name', 'schoolClass:id,name'])->findOrFail($id);

        return ApiResponse::success($this->transform($question), 'Question retrieved.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $question = Question::findOrFail($id);
        $data = $request->validate($this->rules($branchId, partial: true));

        $this->assertOptionsValid($data + ['type' => $data['type'] ?? $question->type]);

        $question->update($data);

        return ApiResponse::success($this->transform($question->fresh(['subject', 'schoolClass'])), 'Question updated.');
    }

    public function destroy(int $id): JsonResponse
    {
        Question::findOrFail($id)->delete();

        return ApiResponse::success(null, 'Question removed.');
    }

    /**
     * A multiple-choice question with no correct option marked is unusable on a paper, and the
     * mistake is invisible until someone tries to mark it — so it is refused at entry.
     */
    private function assertOptionsValid(array $data): void
    {
        if (($data['type'] ?? null) !== 'mcq') {
            return;
        }

        $options = $data['options'] ?? [];
        abort_if(count($options) < 2, 422, 'A multiple-choice question needs at least two options.');
        abort_unless(
            collect($options)->contains(fn ($o) => ! empty($o['is_correct'])),
            422,
            'Mark which option is correct.',
        );
    }

    private function rules(int $branchId, bool $partial = false): array
    {
        $req = $partial ? 'sometimes|required' : 'required';

        return [
            'subject_id' => [$partial ? 'sometimes' : 'required', 'integer', Rule::exists('subjects', 'id')->where('branch_id', $branchId)],
            'class_id' => ['nullable', 'integer', Rule::exists('classes', 'id')->where('branch_id', $branchId)],
            'type' => [$req, Rule::in(Question::TYPES)],
            'difficulty' => ['sometimes', Rule::in(Question::DIFFICULTIES)],
            'marks' => ['sometimes', 'numeric', 'min:0.5'],
            'body' => [$req, 'string'],
            'body_bn' => ['nullable', 'string'],
            'options' => ['nullable', 'array'],
            'options.*.text' => ['required_with:options', 'string'],
            'options.*.is_correct' => ['sometimes', 'boolean'],
            'answer' => ['nullable', 'string'],
            'status' => ['sometimes', 'boolean'],
        ];
    }

    private function transform(Question $q): array
    {
        return [
            'id' => $q->id,
            'subject_id' => $q->subject_id,
            'subject_name' => $q->subject?->name,
            'class_id' => $q->class_id,
            'class_name' => $q->schoolClass?->name,
            'type' => $q->type,
            'difficulty' => $q->difficulty,
            'marks' => (float) $q->marks,
            'body' => $q->body,
            'body_bn' => $q->body_bn,
            'options' => $q->options ?? [],
            'answer' => $q->answer,
            'status' => (bool) $q->status,
        ];
    }
}
