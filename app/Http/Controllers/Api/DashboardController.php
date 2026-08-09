<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance\EmployeeAttendance;
use App\Models\Attendance\Holiday;
use App\Models\Attendance\StudentAttendance;
use App\Models\Examinations\Mark;
use App\Models\Examinations\StudentExamResult;
use App\Models\Fees\FeeCollection;
use App\Models\Fees\StudentFee;
use App\Models\Hr\Employee;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    /**
     * Top-line counters plus the "needs attention" queue (the richer charts/notices on the
     * dashboard are still frontend placeholder data — a full real-data rebuild of those is a
     * separate feature). Short TTL: cheap to recompute, doesn't need to be exact to the second.
     */
    public function index(): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $today = now()->toDateString();

        $data = Cache::remember("dashboard:{$branchId}:{$today}", 300, function () use ($today) {
            $attendanceToday = StudentAttendance::where('date', $today)->get()->countBy('status');

            return [
                'total_students' => Student::where('status', 'active')->count(),
                'present_today' => ($attendanceToday->get('present') ?? 0) + ($attendanceToday->get('late') ?? 0),
                'absent_today' => ($attendanceToday->get('absent') ?? 0) + ($attendanceToday->get('leave') ?? 0) + ($attendanceToday->get('half_day') ?? 0),
                'collection_today' => (float) FeeCollection::whereDate('collected_at', $today)->sum('total_amount'),
                'attention' => $this->attention($today),
            ];
        });

        return ApiResponse::success($data, 'Dashboard summary');
    }

    /**
     * Unfinished work, each item naming the exact task and where to go to clear it.
     * Ordered most-urgent first so the UI can render it top-down without re-sorting.
     * Every query here is branch-scoped by the global scope and hits an existing index.
     *
     * @return list<array{key: string, severity: string, title: string, detail: string, count: int, link: string}>
     */
    private function attention(string $today): array
    {
        $items = [];

        // Attendance is only outstanding on a working day — a holiday has nothing to mark.
        $isHoliday = Holiday::where('date', $today)->where('status', true)->exists();

        if (! $isHoliday) {
            $enrolled = Enrollment::current()->distinct()->count('student_id');
            $marked = StudentAttendance::where('date', $today)->distinct()->count('student_id');

            if ($enrolled > 0 && $marked < $enrolled) {
                $items[] = [
                    'key' => 'student-attendance',
                    'severity' => 'warning',
                    'title' => 'Student attendance not finished',
                    'detail' => 'Finish today’s attendance before the day closes.',
                    'count' => $enrolled - $marked,
                    'link' => '/attendance',
                ];
            }

            $staff = Employee::where('status', 'active')->count();
            $staffMarked = EmployeeAttendance::where('date', $today)->distinct()->count('employee_id');

            if ($staff > 0 && $staffMarked < $staff) {
                $items[] = [
                    'key' => 'staff-attendance',
                    'severity' => 'info',
                    'title' => 'Staff attendance not finished',
                    'detail' => 'Mark the remaining staff for today.',
                    'count' => $staff - $staffMarked,
                    'link' => '/attendance?tab=take-employees',
                ];
            }
        }

        // Exams carrying marks but no processed result — the work is done, the output isn't.
        $examsWithMarks = Mark::query()->distinct()->pluck('exam_id');
        $examsProcessed = StudentExamResult::query()->distinct()->pluck('exam_id');
        $pendingResults = $examsWithMarks->diff($examsProcessed);

        if ($pendingResults->isNotEmpty()) {
            $items[] = [
                'key' => 'unprocessed-results',
                'severity' => 'warning',
                'title' => 'Exams awaiting result processing',
                'detail' => 'Marks are in, but results have not been processed yet.',
                'count' => $pendingResults->count(),
                'link' => '/results',
            ];
        }

        $overdue = StudentFee::whereIn('status', ['due', 'partial'])
            ->whereDate('due_date', '<', $today)
            ->count();

        if ($overdue > 0) {
            $items[] = [
                'key' => 'overdue-fees',
                'severity' => 'critical',
                'title' => 'Fee instalments overdue',
                'detail' => 'These instalments are past their due date and unpaid.',
                'count' => $overdue,
                'link' => '/fees?tab=dues',
            ];
        }

        // Critical first, then warning, then info — the UI renders this order as-is.
        $rank = ['critical' => 0, 'warning' => 1, 'info' => 2];
        usort($items, fn ($a, $b) => $rank[$a['severity']] <=> $rank[$b['severity']]);

        return $items;
    }
}
