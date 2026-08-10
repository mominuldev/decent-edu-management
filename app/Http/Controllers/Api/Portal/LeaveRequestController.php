<?php

namespace App\Http\Controllers\Api\Portal;

use App\Http\Controllers\Controller;
use App\Models\Students\StudentLeaveRequest;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use App\Support\PortalContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A family asking for their child to be away.
 *
 * Takes **no student id**, like every other portal route — the subject of the request is whichever
 * child `EnsurePortalScope` resolved from `portal_accounts`, so a guardian of two children switches
 * between them the same way they do everywhere else, and cannot name a third.
 */
class LeaveRequestController extends Controller
{
    public function index(): JsonResponse
    {
        $studentId = app(PortalContext::class)->studentId();

        $rows = StudentLeaveRequest::where('student_id', $studentId)
            ->orderByDesc('from_date')
            ->limit(50)
            ->get()
            ->map(fn (StudentLeaveRequest $r) => $this->present($r));

        return ApiResponse::success($rows, 'Leave requests retrieved.');
    }

    public function store(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $studentId = app(PortalContext::class)->studentId();

        $data = $request->validate([
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        // One pending request per overlapping period: a family that taps twice should not create
        // two things for a teacher to decide.
        $clashes = StudentLeaveRequest::where('student_id', $studentId)
            ->where('status', 'pending')
            ->where('from_date', '<=', $data['to_date'])
            ->where('to_date', '>=', $data['from_date'])
            ->exists();

        abort_if($clashes, 422, 'There is already a pending request covering those dates.');

        $leave = StudentLeaveRequest::create($data + [
            'branch_id' => $branchId,
            'student_id' => $studentId,
            'portal_user_id' => $request->user()->id,
            'status' => 'pending',
        ]);

        return ApiResponse::success($this->present($leave), 'Leave request submitted.', status: 201);
    }

    /** A family may withdraw a request nobody has decided yet — and nothing else. */
    public function destroy(int $id): JsonResponse
    {
        $studentId = app(PortalContext::class)->studentId();

        $leave = StudentLeaveRequest::where('student_id', $studentId)->findOrFail($id);

        abort_unless($leave->status === 'pending', 422, 'That request has already been decided.');

        $leave->delete();

        return ApiResponse::success(null, 'Leave request withdrawn.');
    }

    /** @return array<string, mixed> */
    private function present(StudentLeaveRequest $r): array
    {
        return [
            'id' => $r->id,
            'from_date' => $r->from_date?->toDateString(),
            'to_date' => $r->to_date?->toDateString(),
            'reason' => $r->reason,
            'status' => $r->status,
            'decision_note' => $r->decision_note,
            'decided_at' => $r->decided_at?->toIso8601String(),
        ];
    }

    /** Statuses a decision may set. Shared with the staff-side controller. */
    public static function decisionRule(): Rule|string
    {
        return Rule::in(['approved', 'rejected']);
    }
}
