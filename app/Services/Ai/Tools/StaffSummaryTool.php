<?php

namespace App\Services\Ai\Tools;

use App\Models\Hr\Employee;

class StaffSummaryTool implements AssistantTool
{
    public function name(): string
    {
        return 'staff_summary';
    }

    public function description(): string
    {
        return 'Headcount for this branch split into teachers and other staff, with a breakdown '
            .'by designation and department. Call this for questions about how many teachers or '
            .'staff there are. Returns counts only, never a staff list or salaries.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass];
    }

    public function run(array $input): array
    {
        $employees = Employee::with(['designation:id,name', 'hrSection:id,name'])
            ->where('status', 'active')
            ->get();

        return [
            'teachers' => $employees->where('employee_type', 'teacher')->count(),
            'staff' => $employees->where('employee_type', 'staff')->count(),
            'by_designation' => $employees->groupBy(fn (Employee $e) => $e->designation?->name ?? 'Unassigned')
                ->map->count()->sortDesc()->all(),
            'by_department' => $employees->groupBy(fn (Employee $e) => $e->hrSection?->name ?? 'Unassigned')
                ->map->count()->sortDesc()->all(),
        ];
    }
}
