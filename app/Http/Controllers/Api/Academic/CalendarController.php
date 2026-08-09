<?php

namespace App\Http\Controllers\Api\Academic;

use App\Enums\Cms\ContentStatus;
use App\Http\Controllers\Controller;
use App\Models\Attendance\Holiday;
use App\Models\Branch;
use App\Models\Cms\Event;
use App\Models\Examinations\ExamRoutine;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * One feed for everything dated in a branch. Holidays live in Attendance, events in the CMS
 * and exam dates in Examinations, and until now none of them could see the others — so an
 * exam could be scheduled on a holiday with nothing to warn anyone.
 *
 * Read-only and additive: each entry says which module owns it and links back there, rather
 * than this becoming a fourth place things are created.
 */
class CalendarController extends Controller
{
    /** Days a branch does not teach. Stored on branches.settings, defaulting to Friday. */
    public const DEFAULT_WEEKEND = ['friday'];

    public function index(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();

        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);

        $from = Carbon::parse($data['from'])->toDateString();
        $to = Carbon::parse($data['to'])->toDateString();

        $entries = collect()
            ->merge($this->holidays($from, $to))
            ->merge($this->exams($from, $to))
            ->merge($this->events($from, $to))
            ->sortBy(['start', 'title'])
            ->values();

        return ApiResponse::success([
            'from' => $from,
            'to' => $to,
            'weekend_days' => $this->weekendDays($branchId),
            'entries' => $entries,
        ], 'Calendar retrieved.');
    }

    private function holidays(string $from, string $to)
    {
        return Holiday::whereBetween('date', [$from, $to])
            ->where('status', true)
            ->get()
            ->map(fn (Holiday $h) => [
                'source' => 'holiday',
                'id' => $h->id,
                'title' => $h->title,
                'title_bn' => $h->name_bn,
                'start' => $h->date?->toDateString() ?? (string) $h->date,
                'end' => $h->date?->toDateString() ?? (string) $h->date,
                'kind' => $h->type,
                'link' => '/attendance?tab=holidays',
            ]);
    }

    /**
     * Exam dates come from the routine, which has one row per subject sitting — collapsed to
     * one entry per exam per day so a five-subject day is not five identical calendar rows.
     */
    private function exams(string $from, string $to)
    {
        return ExamRoutine::with('exam')
            ->whereBetween('exam_date', [$from, $to])
            ->get()
            ->groupBy(fn (ExamRoutine $r) => $r->exam_id.':'.($r->exam_date?->toDateString() ?? $r->exam_date))
            ->map(function ($group) {
                $first = $group->first();
                $date = $first->exam_date?->toDateString() ?? (string) $first->exam_date;

                return [
                    'source' => 'exam',
                    'id' => $first->exam_id,
                    'title' => $first->exam?->name ?? 'Exam',
                    'title_bn' => $first->exam?->name_bn,
                    'start' => $date,
                    'end' => $date,
                    'kind' => 'exam',
                    'subject_count' => $group->count(),
                    'link' => '/exams',
                ];
            })
            ->values();
    }

    private function events(string $from, string $to)
    {
        return Event::query()
            ->where('status', ContentStatus::Published)
            ->where(fn ($q) => $q->whereBetween('starts_at', [$from.' 00:00:00', $to.' 23:59:59'])
                ->orWhereBetween('ends_at', [$from.' 00:00:00', $to.' 23:59:59']))
            ->get()
            ->map(fn (Event $e) => [
                'source' => 'event',
                'id' => $e->id,
                'title' => $e->title,
                'title_bn' => null,
                'start' => $e->starts_at?->toDateString(),
                'end' => ($e->ends_at ?? $e->starts_at)?->toDateString(),
                'kind' => 'event',
                'link' => '/cms?tab=events',
            ]);
    }

    /** @return list<string> */
    private function weekendDays(int $branchId): array
    {
        $settings = Branch::find($branchId)?->settings ?? [];

        $days = $settings['weekend_days'] ?? self::DEFAULT_WEEKEND;

        return is_array($days) ? array_values($days) : self::DEFAULT_WEEKEND;
    }
}
