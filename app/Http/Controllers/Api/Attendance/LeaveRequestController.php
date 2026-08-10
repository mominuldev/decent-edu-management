<?php

namespace App\Http\Controllers\Api\Attendance;

use App\Http\Controllers\Controller;
use App\Models\Attendance\StudentAttendance;
use App\Models\Students\Enrollment;
use App\Models\Students\StudentLeaveRequest;
use App\Policies\TeachingPolicy;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The staff side of a leave request: what is waiting to be decided, and deciding it.
 *
 * Approving one writes `leave` into attendance for every date it covers. That is the point of the
 * feature — the status has existed since the beginning and nothing ever set it deliberately, so
 * an authorised absence looked identical to an unexplained one in every report.
 */
class LeaveRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        app(BranchContext::class)->idOrFail();

        $data = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected'])],
            'class_config_id' => ['nullable', 'integer'],
        ]);

        $rows = StudentLeaveRequest::with(['student:id,name,student_uid'])
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s), fn ($q) => $q->where('status', 'pending'))
            ->when(
                $data['class_config_id'] ?? null,
                fn ($q, $id) => $q->whereIn(
                    'student_id',
                    Enrollment::where('class_config_id', $id)->current()->select('student_id'),
                ),
            )
            ->orderBy('from_date')
            ->limit(200)
            ->get()
            ->map(fn (StudentLeaveRequest $r) => [
                'id' => $r->id,
                'student_id' => $r->student_id,
                'student' => $r->student?->name,
                'student_uid' => $r->student?->student_uid,
                'from_date' => $r->from_date?->toDateString(),
                'to_date' => $r->to_date?->toDateString(),
                'days' => $r->dates()->count(),
                'reason' => $r->reason,
                'status' => $r->status,
            ]);

        return ApiResponse::success($rows, 'Leave requests retrieved.');
    }

    public function decide(Request $request, int $id): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $leave = StudentLeaveRequest::findOrFail($id);

        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'decision_note' => ['nullable', 'string', 'max:1000'],
        ]);

        abort_unless($leave->status === 'pending', 422, 'That request has already been decided.');

        // Same ownership rule as taking the register — deciding a child's absence is a class
        // teacher's job, and an administrator holding `attendance.configure` is not narrowed.
        $enrollment = Enrollment::where('student_id', $leave->student_id)->current()->first();

        abort_unless(
            $enrollment !== null && app(TeachingPolicy::class)->takeAttendance($request->user(), $enrollment->class_config_id),
            403,
            'You can only decide leave for classes you are the class teacher of.',
        );

        DB::transaction(function () use ($leave, $data, $request, $branchId, $enrollment) {
            $leave->update($data + ['decided_by' => $request->user()->id, 'decided_at' => now()]);

            if ($data['status'] !== 'approved') {
                return;
            }

            // Mark the days off. An existing row is updated rather than skipped: a day already
            // marked absent is exactly the one this decision is meant to reclassify.
            $rows = $leave->dates()->map(fn ($date) => [
                'branch_id' => $branchId,
                'student_id' => $leave->student_id,
                'enrollment_id' => $enrollment->id,
                'class_config_id' => $enrollment->class_config_id,
                'date' => $date->toDateString(),
                'status' => 'leave',
                'remarks' => 'Approved leave: '.str($leave->reason)->limit(100),
                'marked_by' => $request->user()->id,
                'source' => 'manual',
                'deleted_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ])->all();

            foreach (array_chunk($rows, 200) as $chunk) {
                StudentAttendance::upsert(
                    $chunk,
                    ['branch_id', 'student_id', 'date'],
                    ['enrollment_id', 'class_config_id', 'status', 'remarks', 'marked_by', 'source', 'deleted_at', 'updated_at'],
                );
            }
        });

        return ApiResponse::success(['status' => $leave->fresh()->status], 'Leave request decided.');
    }
}
