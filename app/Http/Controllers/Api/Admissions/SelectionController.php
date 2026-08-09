<?php

namespace App\Http\Controllers\Api\Admissions;

use App\Http\Controllers\Controller;
use App\Models\Admissions\AdmissionApplication;
use App\Models\Admissions\AdmissionApplicationMark;
use App\Models\Admissions\AdmissionExamSubject;
use App\Models\Admissions\AdmissionYear;
use App\Support\Admissions\SelectionEngine;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Entrance papers, applicant marks, and running the selection for a drive. */
class SelectionController extends Controller
{
    /** The drive's entrance papers and how much of the score each carries. */
    public function papers(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate([
            'admission_year_id' => ['required', 'integer', Rule::exists('admission_years', 'id')->where('branch_id', $branchId)],
        ]);

        $papers = AdmissionExamSubject::with('subject:id,name')
            ->where('admission_year_id', $data['admission_year_id'])
            ->orderBy('serial')->orderBy('id')
            ->get();

        return ApiResponse::success([
            'papers' => $papers->map(fn (AdmissionExamSubject $p) => [
                'id' => $p->id,
                'subject_id' => $p->subject_id,
                'subject_name' => $p->subject?->name,
                'total_marks' => (float) $p->total_marks,
                'weight_percent' => (float) $p->weight_percent,
            ])->values(),
            'total_weight' => round((float) $papers->sum('weight_percent'), 2),
        ], 'Entrance papers retrieved.');
    }

    /**
     * Replace the drive's entrance papers. Weights are validated as a set, because the
     * meaningful constraint is that they total 100% — not anything about one paper.
     */
    public function savePapers(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate([
            'admission_year_id' => ['required', 'integer', Rule::exists('admission_years', 'id')->where('branch_id', $branchId)],
            'papers' => ['present', 'array'],
            'papers.*.subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->where('branch_id', $branchId)],
            'papers.*.total_marks' => ['required', 'numeric', 'min:1'],
            'papers.*.weight_percent' => ['required', 'numeric', 'min:0.01', 'max:100'],
        ]);

        if ($data['papers'] !== []) {
            $total = round(collect($data['papers'])->sum('weight_percent'), 2);
            abort_if(abs($total - 100) > 0.01, 422, "Weights total {$total}% — they must total exactly 100%.");

            $subjectIds = collect($data['papers'])->pluck('subject_id');
            abort_if($subjectIds->duplicates()->isNotEmpty(), 422, 'Each subject may appear only once.');
        }

        DB::transaction(function () use ($data, $branchId) {
            AdmissionExamSubject::where('admission_year_id', $data['admission_year_id'])->delete();

            foreach ($data['papers'] as $index => $paper) {
                AdmissionExamSubject::create([
                    'branch_id' => $branchId,
                    'admission_year_id' => $data['admission_year_id'],
                    'subject_id' => $paper['subject_id'],
                    'total_marks' => $paper['total_marks'],
                    'weight_percent' => $paper['weight_percent'],
                    'serial' => $index,
                ]);
            }
        });

        return $this->papers($request);
    }

    /** Enter or update one applicant's entrance marks. */
    public function saveMarks(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate([
            'admission_application_id' => ['required', 'integer', Rule::exists('admission_applications', 'id')->where('branch_id', $branchId)],
            'marks' => ['required', 'array', 'min:1'],
            'marks.*.admission_exam_subject_id' => ['required', 'integer', Rule::exists('admission_exam_subjects', 'id')->where('branch_id', $branchId)],
            'marks.*.obtained' => ['required', 'numeric', 'min:0'],
        ]);

        $papers = AdmissionExamSubject::whereIn(
            'id',
            collect($data['marks'])->pluck('admission_exam_subject_id')
        )->get()->keyBy('id');

        foreach ($data['marks'] as $mark) {
            $paper = $papers->get($mark['admission_exam_subject_id']);

            abort_if(
                $paper && $mark['obtained'] > (float) $paper->total_marks,
                422,
                "A mark exceeds that paper's total of {$paper->total_marks}.",
            );
        }

        DB::transaction(function () use ($data, $branchId) {
            foreach ($data['marks'] as $mark) {
                AdmissionApplicationMark::updateOrCreate(
                    [
                        'admission_application_id' => $data['admission_application_id'],
                        'admission_exam_subject_id' => $mark['admission_exam_subject_id'],
                    ],
                    ['branch_id' => $branchId, 'obtained' => $mark['obtained']],
                );
            }
        });

        return ApiResponse::success(null, 'Marks saved.');
    }

    /**
     * Rank the applicants and fill the seats. Re-runnable while nobody has been converted —
     * once an applicant is admitted their seat is committed and a re-run must not move them.
     */
    public function run(Request $request, int $id): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $year = AdmissionYear::findOrFail($id);

        $data = $request->validate([
            // Passing the stored seed reproduces a previous lottery exactly.
            'seed' => ['nullable', 'integer', 'min:1'],
        ]);

        $result = (new SelectionEngine($branchId))->run($year, $data['seed'] ?? null);

        return ApiResponse::success(
            $result,
            "{$result['selected']} selected, {$result['waiting']} on the waiting list.",
        );
    }

    /** The ranked list produced by the last run. */
    public function meritList(Request $request, int $id): JsonResponse
    {
        AdmissionYear::findOrFail($id); // branch-scoped existence check

        $applications = AdmissionApplication::with('quota:id,name')
            ->where('admission_year_id', $id)
            ->whereIn('status', ['selected', 'waiting', 'admitted'])
            ->orderByRaw('score IS NULL')
            ->orderByDesc('score')
            ->orderBy('id')
            ->get();

        return ApiResponse::success(
            $applications->values()->map(fn (AdmissionApplication $a, int $i) => [
                'rank' => $i + 1,
                'application_no' => $a->application_no,
                'name' => $a->name,
                'quota' => $a->quota?->name,
                'score' => $a->score === null ? null : (float) $a->score,
                'status' => $a->status,
            ]),
            'Merit list retrieved.',
        );
    }
}
