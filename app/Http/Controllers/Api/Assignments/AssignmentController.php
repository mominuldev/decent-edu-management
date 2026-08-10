<?php

namespace App\Http\Controllers\Api\Assignments;

use App\Http\Controllers\Controller;
use App\Models\Assignments\Assignment;
use App\Models\Assignments\AssignmentSubmission;
use App\Models\Students\Enrollment;
use App\Policies\TeachingPolicy;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Setting and marking homework.
 *
 * Ownership is the same rule as marks entry: a teacher may only set work for a subject they are
 * assigned to teach, checked through {@see TeachingPolicy}. Someone holding
 * `assignments.configure` — a head teacher, an administrator — is not narrowed.
 */
class AssignmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();

        $data = $request->validate([
            'class_config_id' => ['nullable', 'integer', Rule::exists('class_configs', 'id')->where('branch_id', $branchId)],
            'subject_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['draft', 'published'])],
            'mine' => ['nullable', 'boolean'],
        ]);

        $rows = Assignment::with(['classConfig.schoolClass', 'classConfig.section', 'classConfig.shift', 'subject', 'employee'])
            ->withCount([
                'submissions as submitted_count' => fn ($q) => $q->whereIn('status', ['submitted', 'marked']),
            ])
            ->when($data['class_config_id'] ?? null, fn ($q, $id) => $q->where('class_config_id', $id))
            ->when($data['subject_id'] ?? null, fn ($q, $id) => $q->where('subject_id', $id))
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            // "Mine" is resolved from the session, never from a parameter naming an employee.
            ->when(
                $request->boolean('mine'),
                fn ($q) => $q->where('employee_id', $request->user()?->currentEmployee()?->id ?? 0),
            )
            ->orderByDesc('due_at')
            ->limit(200)
            ->get()
            ->map(fn (Assignment $a) => $this->present($a));

        return ApiResponse::success($rows, 'Assignments retrieved.');
    }

    public function show(int $id): JsonResponse
    {
        $assignment = Assignment::with([
            'classConfig.schoolClass', 'classConfig.section', 'classConfig.shift', 'subject', 'employee',
            'submissions.student:id,name,student_uid',
        ])->findOrFail($id);

        return ApiResponse::success(
            $this->present($assignment) + [
                'submissions' => $assignment->submissions->map(fn (AssignmentSubmission $s) => [
                    'id' => $s->id,
                    'student_id' => $s->student_id,
                    'student' => $s->student?->name,
                    'student_uid' => $s->student?->student_uid,
                    'status' => $s->status,
                    'submitted_at' => $s->submitted_at?->toIso8601String(),
                    'marks' => $s->marks,
                    'remarks' => $s->remarks,
                ])->values(),
            ],
            'Assignment retrieved.',
        );
    }

    public function store(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $this->validated($request, $branchId);

        $this->assertMayTeach($request, (int) $data['class_config_id'], (int) $data['subject_id']);

        $employeeId = $request->user()?->currentEmployee()?->id;
        abort_if($employeeId === null, 409, 'Your login is not linked to an employee record, so it cannot author homework.');

        $assignment = Assignment::create($data + [
            'branch_id' => $branchId,
            'employee_id' => $employeeId,
            'published_at' => ($data['status'] ?? 'draft') === 'published' ? now() : null,
            'created_by' => $request->user()->id,
        ]);

        // Every currently-enrolled student gets a row up front, so the marking screen is a list to
        // work down rather than a form to remember to open.
        $this->seedSubmissions($assignment);

        return ApiResponse::success($this->present($assignment->fresh($this->relations())), 'Assignment created.', status: 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $assignment = Assignment::findOrFail($id);
        $data = $this->validated($request, $branchId);

        $this->assertMayTeach($request, (int) $data['class_config_id'], (int) $data['subject_id']);

        $assignment->update($data + [
            // Stamped the first time it is published and never moved again — "published_at" is
            // when families first saw it, not when it was last edited.
            'published_at' => ($data['status'] ?? $assignment->status) === 'published'
                ? ($assignment->published_at ?? now())
                : null,
        ]);

        if ($assignment->wasChanged('class_config_id')) {
            $this->seedSubmissions($assignment);
        }

        return ApiResponse::success($this->present($assignment->fresh($this->relations())), 'Assignment updated.');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $assignment = Assignment::findOrFail($id);
        $this->assertMayTeach($request, $assignment->class_config_id, $assignment->subject_id);

        $assignment->delete();

        return ApiResponse::success(null, 'Assignment deleted.');
    }

    /** Record what came back, for one or many students at once. */
    public function recordSubmissions(Request $request, int $id): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $assignment = Assignment::findOrFail($id);

        $this->assertMayTeach($request, $assignment->class_config_id, $assignment->subject_id);

        $data = $request->validate([
            'entries' => ['required', 'array', 'min:1', 'max:300'],
            'entries.*.student_id' => ['required', 'integer'],
            'entries.*.status' => ['required', Rule::in(['pending', 'submitted', 'marked'])],
            'entries.*.marks' => ['nullable', 'numeric', 'min:0'],
            'entries.*.remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $enrolled = Enrollment::where('class_config_id', $assignment->class_config_id)
            ->current()
            ->pluck('student_id')
            ->flip();

        $rows = [];
        foreach ($data['entries'] as $i => $entry) {
            abort_unless(
                $enrolled->has((int) $entry['student_id']),
                422,
                "Entry {$i}: that student is not currently enrolled in this class.",
            );

            $rows[] = [
                'branch_id' => $branchId,
                'assignment_id' => $assignment->id,
                'student_id' => $entry['student_id'],
                'status' => $entry['status'],
                'marks' => $entry['marks'] ?? null,
                'remarks' => $entry['remarks'] ?? null,
                'submitted_at' => $entry['status'] === 'pending' ? null : now(),
                'marked_by' => $entry['status'] === 'marked' ? $request->user()->id : null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::transaction(function () use ($rows) {
            foreach (array_chunk($rows, 200) as $chunk) {
                AssignmentSubmission::upsert(
                    $chunk,
                    ['assignment_id', 'student_id'],
                    ['status', 'marks', 'remarks', 'submitted_at', 'marked_by', 'updated_at'],
                );
            }
        });

        return ApiResponse::success(['recorded' => count($rows)], 'Submissions recorded.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, int $branchId): array
    {
        return $request->validate([
            'class_config_id' => ['required', 'integer', Rule::exists('class_configs', 'id')->where('branch_id', $branchId)],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->where('branch_id', $branchId)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'due_at' => ['required', 'date'],
            'attachment_asset_id' => ['nullable', 'integer', Rule::exists('media', 'id')->where('branch_id', $branchId)],
            'status' => ['sometimes', Rule::in(['draft', 'published'])],
        ]);
    }

    private function assertMayTeach(Request $request, int $classConfigId, int $subjectId): void
    {
        abort_unless(
            app(TeachingPolicy::class)->enterMarks($request->user(), $classConfigId, $subjectId),
            403,
            'You can only set homework for subjects you are assigned to teach.',
        );
    }

    /** Give every currently-enrolled student a pending row. Idempotent. */
    private function seedSubmissions(Assignment $assignment): void
    {
        $rows = Enrollment::where('class_config_id', $assignment->class_config_id)
            ->current()
            ->pluck('student_id')
            ->map(fn (int $studentId) => [
                'branch_id' => $assignment->branch_id,
                'assignment_id' => $assignment->id,
                'student_id' => $studentId,
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ])
            ->all();

        if ($rows === []) {
            return;
        }

        // `updateColumns: []` makes this insert-or-ignore: re-running must not wipe a submission
        // a student has already made.
        foreach (array_chunk($rows, 300) as $chunk) {
            AssignmentSubmission::upsert($chunk, ['assignment_id', 'student_id'], []);
        }
    }

    /** @return list<string> */
    private function relations(): array
    {
        return ['classConfig.schoolClass', 'classConfig.section', 'classConfig.shift', 'subject', 'employee'];
    }

    /** @return array<string, mixed> */
    private function present(Assignment $a): array
    {
        return [
            'id' => $a->id,
            'title' => $a->title,
            'description' => $a->description,
            'due_at' => $a->due_at?->toIso8601String(),
            'status' => $a->status,
            'published_at' => $a->published_at?->toIso8601String(),
            'class_config_id' => $a->class_config_id,
            'class' => $a->classConfig?->label(),
            'subject_id' => $a->subject_id,
            'subject' => $a->subject?->name,
            'teacher' => $a->employee?->name,
            'attachment_asset_id' => $a->attachment_asset_id,
            'submitted_count' => $a->submitted_count ?? null,
        ];
    }
}
