<?php

namespace App\Services\Ai\Tools;

use App\Enums\Cms\ContentStatus;
use App\Models\Attendance\Holiday;
use App\Models\Cms\Event;
use App\Models\Examinations\ExamRoutine;
use Illuminate\Support\Carbon;

class BranchCalendarTool implements AssistantTool
{
    public function name(): string
    {
        return 'branch_calendar';
    }

    public function description(): string
    {
        return 'Dated events for this branch in a range: holidays, exam days and published events. '
            .'Call this for questions about what is coming up, when an exam is, or whether a date '
            .'is a holiday. Today\'s date is included in the reply so relative dates can be resolved.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'from' => ['type' => 'string', 'description' => 'Start date, YYYY-MM-DD. Defaults to today.'],
                'to' => ['type' => 'string', 'description' => 'End date, YYYY-MM-DD. Defaults to 30 days from the start.'],
            ],
        ];
    }

    public function run(array $input): array
    {
        $from = $this->date($input['from'] ?? null, now());
        $to = $this->date($input['to'] ?? null, Carbon::parse($from)->addDays(30));

        $holidays = Holiday::whereBetween('date', [$from, $to])->where('status', true)->get()
            ->map(fn (Holiday $h) => ['date' => $h->date?->toDateString(), 'title' => $h->title, 'kind' => 'holiday']);

        // One entry per exam per day, not one per subject sitting — the same
        // collapse the academic calendar feed does.
        $exams = ExamRoutine::with('exam:id,name')
            ->whereBetween('exam_date', [$from, $to])
            ->get()
            ->groupBy(fn (ExamRoutine $r) => $r->exam_id.':'.$r->exam_date?->toDateString())
            ->map(fn ($group) => [
                'date' => $group->first()->exam_date?->toDateString(),
                'title' => $group->first()->exam?->name ?? 'Exam',
                'kind' => 'exam',
                'subjects' => $group->count(),
            ])->values();

        $events = Event::where('status', ContentStatus::Published)
            ->whereBetween('starts_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->get()
            ->map(fn (Event $e) => ['date' => $e->starts_at?->toDateString(), 'title' => $e->title, 'kind' => 'event']);

        return [
            'today' => now()->toDateString(),
            'from' => $from,
            'to' => $to,
            'entries' => $holidays->merge($exams)->merge($events)->sortBy('date')->values()->all(),
        ];
    }

    private function date(?string $value, Carbon $default): string
    {
        try {
            return filled($value) ? Carbon::parse($value)->toDateString() : $default->toDateString();
        } catch (\Throwable) {
            return $default->toDateString();
        }
    }
}
