<?php

namespace App\Services\Ai;

use App\Services\Ai\Tools\AssistantTool;
use App\Services\Ai\Tools\AttendanceStatsTool;
use App\Services\Ai\Tools\BranchCalendarTool;
use App\Services\Ai\Tools\ExamResultsSummaryTool;
use App\Services\Ai\Tools\FeeDuesSummaryTool;
use App\Services\Ai\Tools\StaffSummaryTool;
use App\Services\Ai\Tools\StudentCountsTool;

/**
 * The complete list of things the assistant can look up — same idea as the
 * ReportRegistry slug whitelist: a name that is not in this map does not
 * resolve, so a hallucinated or injected tool call fails closed rather than
 * reaching an arbitrary class.
 */
class ToolRegistry
{
    /** @var array<string, class-string<AssistantTool>> */
    private const TOOLS = [
        'student_counts' => StudentCountsTool::class,
        'fee_dues_summary' => FeeDuesSummaryTool::class,
        'attendance_stats' => AttendanceStatsTool::class,
        'exam_results_summary' => ExamResultsSummaryTool::class,
        'staff_summary' => StaffSummaryTool::class,
        'branch_calendar' => BranchCalendarTool::class,
    ];

    /** Tool definitions in the shape the Messages API expects. */
    public function definitions(): array
    {
        return collect(self::TOOLS)
            ->map(function (string $class) {
                /** @var AssistantTool $tool */
                $tool = app($class);

                return [
                    'name' => $tool->name(),
                    'description' => $tool->description(),
                    'input_schema' => $tool->inputSchema(),
                ];
            })
            ->values()
            ->all();
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, self::TOOLS);
    }

    /**
     * Run a tool and return its summary. A failure is returned as data rather
     * than thrown: the model is told what went wrong and can try another
     * approach, which beats collapsing the whole turn.
     *
     * @param  array<string, mixed>  $input
     * @return array{output: array<string, mixed>, is_error: bool}
     */
    public function run(string $name, array $input): array
    {
        if (! $this->has($name)) {
            return ['output' => ['error' => 'No tool named "'.$name.'" exists.'], 'is_error' => true];
        }

        try {
            /** @var AssistantTool $tool */
            $tool = app(self::TOOLS[$name]);

            return ['output' => $tool->run($input), 'is_error' => false];
        } catch (\Throwable $e) {
            report($e);

            return ['output' => ['error' => 'That lookup failed: '.$e->getMessage()], 'is_error' => true];
        }
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys(self::TOOLS);
    }
}
