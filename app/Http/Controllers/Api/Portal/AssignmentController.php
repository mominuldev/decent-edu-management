<?php

namespace App\Http\Controllers\Api\Portal;

use App\Http\Controllers\Controller;
use App\Models\Assignments\Assignment;
use App\Models\Assignments\AssignmentSubmission;
use App\Models\Students\Enrollment;
use App\Support\ApiResponse;
use App\Support\PortalContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Homework, as a family sees it.
 *
 * Takes **no student id**, like every other portal route: the readable student comes from
 * `PortalContext`, which `EnsurePortalScope` resolved from `portal_accounts`. Draft work is
 * invisible — a teacher preparing next week's homework must not have it appear tonight.
 */
class AssignmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $studentId = app(PortalContext::class)->studentId();

        $classConfigId = Enrollment::where('student_id', $studentId)->current()->value('class_config_id');

        if ($classConfigId === null) {
            return ApiResponse::success([], 'No current enrolment.');
        }

        // `upcoming=1` is what the overview asks for; the full list is the default.
        $upcomingOnly = $request->boolean('upcoming');

        $assignments = Assignment::with(['subject:id,name', 'employee:id,name'])
            ->published()
            ->where('class_config_id', $classConfigId)
            ->when($upcomingOnly, fn ($q) => $q->where('due_at', '>=', now()->startOfDay()))
            ->orderBy('due_at', $upcomingOnly ? 'asc' : 'desc')
            ->limit($upcomingOnly ? 5 : 100)
            ->get();

        $submissions = AssignmentSubmission::where('student_id', $studentId)
            ->whereIn('assignment_id', $assignments->pluck('id'))
            ->get()
            ->keyBy('assignment_id');

        $rows = $assignments->map(function (Assignment $a) use ($submissions) {
            $mine = $submissions->get($a->id);

            return [
                'id' => $a->id,
                'title' => $a->title,
                'description' => $a->description,
                'subject' => $a->subject?->name,
                'teacher' => $a->employee?->name,
                'due_at' => $a->due_at?->toIso8601String(),
                'is_overdue' => $a->due_at?->isPast() && ($mine?->status ?? 'pending') === 'pending',
                'attachment_asset_id' => $a->attachment_asset_id,
                // Only this student's own row — never the class's.
                'submission' => [
                    'status' => $mine?->status ?? 'pending',
                    'submitted_at' => $mine?->submitted_at?->toIso8601String(),
                    'marks' => $mine?->marks,
                    'remarks' => $mine?->remarks,
                ],
            ];
        })->values();

        return ApiResponse::success($rows, 'Assignments retrieved.');
    }
}
