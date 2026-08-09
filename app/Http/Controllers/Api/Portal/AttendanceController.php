<?php

namespace App\Http\Controllers\Api\Portal;

use App\Http\Controllers\Controller;
use App\Models\Attendance\Holiday;
use App\Models\Attendance\StudentAttendance;
use App\Support\ApiResponse;
use App\Support\PortalContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AttendanceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $studentId = app(PortalContext::class)->studentId();

        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = Carbon::parse($data['from'] ?? now()->startOfMonth())->toDateString();
        $to = Carbon::parse($data['to'] ?? now()->endOfMonth())->toDateString();

        $rows = StudentAttendance::where('student_id', $studentId)
            ->whereBetween('date', [$from, $to])
            ->orderBy('date')
            ->get();

        $counts = $rows->groupBy('status')->map->count();

        // Present-day percentage over days that were actually marked. Leave is excluded from the
        // denominator, matching how AttendanceMarkCalculator treats it for exam components — a
        // guardian and an exam component must not disagree about the same month.
        $counted = $rows->whereNotIn('status', ['leave'])->count();
        $present = $rows->whereIn('status', ['present', 'late'])->count();

        return ApiResponse::success([
            'from' => $from,
            'to' => $to,
            'summary' => [
                'present' => (int) ($counts['present'] ?? 0),
                'late' => (int) ($counts['late'] ?? 0),
                'absent' => (int) ($counts['absent'] ?? 0),
                'leave' => (int) ($counts['leave'] ?? 0),
                'marked_days' => $rows->count(),
                'percentage' => $counted > 0 ? round($present / $counted * 100, 1) : null,
            ],
            'days' => $rows->map(fn (StudentAttendance $a) => [
                'date' => $a->date?->toDateString(),
                'status' => $a->status,
                'in_time' => $a->in_time,
                'remarks' => $a->remarks,
            ])->values(),
            'holidays' => Holiday::whereBetween('date', [$from, $to])->where('status', true)->get()
                ->map(fn (Holiday $h) => ['date' => $h->date?->toDateString(), 'title' => $h->title])->values(),
        ], 'Attendance retrieved.');
    }
}
