<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admissions\AdmissionApplication;
use App\Models\Attendance\EmployeeAttendance;
use App\Models\Attendance\Holiday;
use App\Models\Attendance\StudentAttendance;
use App\Models\Cms\Notice;
use App\Models\Examinations\ExamRoutine;
use App\Models\Examinations\Mark;
use App\Models\Fees\FeeCollection;
use App\Models\Fees\StudentFee;
use App\Models\Hr\Employee;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    /** Days of attendance history behind the trend chart. */
    private const TREND_DAYS = 14;

    /** Months of collection history behind the revenue chart. */
    private const TREND_MONTHS = 6;

    /** Rows in each of the "latest" lists (notices, exams, admissions). */
    private const LIST_LIMIT = 5;

    /**
     * Everything the dashboard draws: top-line counters, the three trend series, the latest
     * notices/exams/admissions, and the "needs attention" queue.
     *
     * The charts used to be served from a checked-in fixture in the SPA — a file of invented
     * numbers that reported 1,284 students and ৳184,500 collected today to every branch. The
     * landing screen of a system that handles money and attendance is the last place that belongs,
     * so the series are computed here and the fixture is gone.
     *
     * Short TTL: cheap to recompute, doesn't need to be exact to the second.
     */
    public function index(): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $today = now()->toDateString();

        // The dashboard carries no permission of its own — every member of staff needs a landing
        // screen. So the *payload* is filtered instead of the route: a teacher sees the roll and
        // the attendance, and the money figures are simply absent from their response rather than
        // the whole page being refused. Gating the route would have been easier and worse.
        $canSeeMoney = auth()->user()?->can('fees.view') ?? false;

        $data = Cache::remember("dashboard:{$branchId}:{$today}", 300, function () use ($today) {
            $attendanceToday = $this->attendanceCounts($today);

            return [
                'total_students' => Student::where('status', 'active')->count(),
                'present_today' => $this->present($attendanceToday),
                'absent_today' => $this->absent($attendanceToday),
                'collection_today' => (float) FeeCollection::whereDate('collected_at', $today)->sum('total_amount'),
                'outstanding_dues' => $this->outstandingDues(),
                'attendance_trend' => $this->attendanceTrend(),
                'collection_by_month' => $this->collectionByMonth(),
                'enrollment_by_class' => $this->enrollmentByClass(),
                'notices' => $this->recentNotices(),
                'upcoming_exams' => $this->upcomingExams($today),
                'recent_admissions' => $this->recentAdmissions(),
                'attention' => $this->attention($today),
            ];
        });

        // Filtered after the cache, not inside it — the cache key is per branch and per day, so
        // baking a permission into it would serve one role's payload to another.
        if (! $canSeeMoney) {
            $data = Arr::except($data, ['collection_today', 'outstanding_dues', 'collection_by_month']);
            $data['attention'] = array_values(array_filter(
                $data['attention'],
                fn (array $item) => $item['key'] !== 'overdue-fees',
            ));
        }

        return ApiResponse::success($data, 'Dashboard summary');
    }

    /**
     * Counted by the database rather than by hydrating a model per attendance row — this used to
     * load every row recorded today to produce four integers.
     *
     * @return Collection<string, int>
     */
    private function attendanceCounts(string $date): Collection
    {
        return StudentAttendance::query()
            ->where('date', $date)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
    }

    /** @param  Collection<string, int>  $counts */
    private function present(Collection $counts): int
    {
        return (int) $counts->get('present', 0) + (int) $counts->get('late', 0);
    }

    /** @param  Collection<string, int>  $counts */
    private function absent(Collection $counts): int
    {
        return (int) $counts->get('absent', 0) + (int) $counts->get('leave', 0) + (int) $counts->get('half_day', 0);
    }

    /** What is still owed across every unpaid or part-paid instalment. */
    private function outstandingDues(): float
    {
        return (float) StudentFee::whereIn('status', ['due', 'partial'])
            ->selectRaw('COALESCE(SUM(payable_amount + fine_amount - waiver_amount - paid_amount), 0) as total')
            ->value('total');
    }

    /**
     * Present/absent per day over the last fortnight.
     *
     * Only days that carry attendance are returned — a holiday or a day nobody marked is absent
     * from the series rather than drawn as a zero, which would read as "everyone was away".
     *
     * @return list<array{date: string, present: int, absent: int}>
     */
    private function attendanceTrend(): array
    {
        $rows = StudentAttendance::query()
            ->where('date', '>=', now()->subDays(self::TREND_DAYS)->toDateString())
            ->selectRaw('date, status, count(*) as total')
            ->groupBy('date', 'status')
            ->get();

        // `date` is cast to a Carbon, so stringifying it would emit "2026-08-05 00:00:00" onto a
        // chart axis. Format it as the plain date the payload advertises.
        return $rows->groupBy(fn ($r) => Carbon::parse($r->date)->toDateString())
            ->map(fn ($group) => $group->pluck('total', 'status'))
            ->sortKeys()
            ->map(fn (Collection $counts, string $date) => [
                'date' => $date,
                'present' => $this->present($counts),
                'absent' => $this->absent($counts),
            ])
            ->values()
            ->all();
    }

    /**
     * Fee collection totalled per calendar month, oldest first.
     *
     * Grouped in PHP off a lightweight two-column read rather than with a database-specific date
     * function, so MySQL and the sqlite the tests run on agree.
     *
     * @return list<array{month: string, amount: float}>
     */
    private function collectionByMonth(): array
    {
        $since = now()->startOfMonth()->subMonths(self::TREND_MONTHS - 1);

        return FeeCollection::query()
            ->where('collected_at', '>=', $since)
            ->get(['collected_at', 'total_amount'])
            ->groupBy(fn ($c) => $c->collected_at->format('Y-m'))
            ->map(fn ($group) => round((float) $group->sum('total_amount'), 2))
            ->sortKeys()
            ->map(fn (float $amount, string $month) => ['month' => $month, 'amount' => $amount])
            ->values()
            ->all();
    }

    /**
     * Current enrolment split by class and sex, in the class ladder's own order.
     *
     * @return list<array{class: string, boys: int, girls: int, other: int}>
     */
    private function enrollmentByClass(): array
    {
        return Enrollment::query()
            ->current()
            ->join('class_configs', 'student_enrollments.class_config_id', '=', 'class_configs.id')
            ->join('classes', 'class_configs.class_id', '=', 'classes.id')
            ->join('students', 'student_enrollments.student_id', '=', 'students.id')
            ->whereNull('students.deleted_at')
            ->selectRaw('classes.name as class_name, classes.serial as serial, students.sex as sex, count(*) as total')
            ->groupBy('classes.name', 'classes.serial', 'students.sex')
            ->orderBy('classes.serial')
            ->get()
            ->groupBy('class_name')
            ->map(fn ($group) => [
                'class' => (string) $group->first()->class_name,
                'serial' => (int) $group->first()->serial,
                'boys' => (int) $group->firstWhere('sex', 'male')?->total,
                'girls' => (int) $group->firstWhere('sex', 'female')?->total,
                'other' => (int) $group->firstWhere('sex', 'other')?->total,
            ])
            ->sortBy('serial')
            ->map(fn (array $row) => Arr::except($row, 'serial'))
            ->values()
            ->all();
    }

    /** @return list<array{id: int, title: string, is_important: bool, published_at: string|null}> */
    private function recentNotices(): array
    {
        return Notice::query()
            ->where('status', 'published')
            ->orderByDesc('notice_date')
            ->limit(self::LIST_LIMIT)
            ->get(['id', 'title', 'is_important', 'notice_date', 'published_at'])
            ->map(fn (Notice $n) => [
                'id' => $n->id,
                'title' => $n->title,
                'is_important' => (bool) $n->is_important,
                'published_at' => $n->notice_date?->toDateString() ?? $n->published_at?->toDateString(),
            ])
            ->all();
    }

    /** @return list<array{id: int, exam: string, subject: string, date: string|null, room: string|null}> */
    private function upcomingExams(string $today): array
    {
        return ExamRoutine::query()
            ->with(['exam:id,name', 'subject:id,name', 'classConfig.schoolClass:id,name'])
            ->where('exam_date', '>=', $today)
            ->orderBy('exam_date')
            ->limit(self::LIST_LIMIT)
            ->get()
            ->map(fn (ExamRoutine $r) => [
                'id' => $r->id,
                'exam' => trim(($r->exam?->name ?? 'Exam').' — '.($r->classConfig?->schoolClass?->name ?? '')),
                'subject' => $r->subject?->name ?? '',
                'date' => $r->exam_date?->toDateString(),
                'room' => $r->room_no,
            ])
            ->all();
    }

    /** @return list<array{id: int, name: string, status: string, applied_on: string|null}> */
    private function recentAdmissions(): array
    {
        return AdmissionApplication::query()
            ->latest('id')
            ->limit(self::LIST_LIMIT)
            ->get(['id', 'name', 'status', 'created_at'])
            ->map(fn (AdmissionApplication $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'status' => (string) $a->status,
                'applied_on' => $a->created_at?->toDateString(),
            ])
            ->all();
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
        // Asked as one anti-join rather than by plucking every distinct exam id from two tables
        // and diffing them in PHP. The subquery is a raw builder, so it carries no global scope of
        // its own and has to name the branch itself — otherwise another branch's processed results
        // would suppress this branch's outstanding work.
        $branchId = app(BranchContext::class)->idOrFail();

        $pendingResults = Mark::query()
            ->distinct()
            ->whereNotExists(fn ($q) => $q->from('student_exam_results')
                ->whereColumn('student_exam_results.exam_id', 'marks.exam_id')
                ->where('student_exam_results.branch_id', $branchId))
            ->pluck('exam_id');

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
