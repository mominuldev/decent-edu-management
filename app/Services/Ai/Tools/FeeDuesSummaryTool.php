<?php

namespace App\Services\Ai\Tools;

use App\Models\Academic\AcademicYear;
use App\Models\Fees\FeeCollection;
use App\Models\Fees\StudentFee;

class FeeDuesSummaryTool implements AssistantTool
{
    public function name(): string
    {
        return 'fee_dues_summary';
    }

    public function description(): string
    {
        return 'Outstanding fees for this branch: how much is owed, how many students owe it, '
            .'how much is overdue, and what has been collected. Call this for questions about '
            .'money owed, collection progress, or arrears. Returns totals, never a debtor list.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'academic_year' => [
                    'type' => 'string',
                    'description' => 'Academic year name, e.g. "2026". Omit for the current year.',
                ],
            ],
        ];
    }

    public function run(array $input): array
    {
        $year = filled($input['academic_year'] ?? null)
            ? AcademicYear::where('name', $input['academic_year'])->first()
            : AcademicYear::where('is_current', true)->first();

        $fees = StudentFee::query()
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
            ->where('status', '!=', 'paid')
            ->get();

        $today = now()->startOfDay();
        $outstanding = $fees->sum(fn (StudentFee $f) => $f->dueAmount());
        $overdue = $fees->filter(fn (StudentFee $f) => $f->due_date && $today->gt($f->due_date));

        return [
            'academic_year' => $year?->name,
            'outstanding_total' => round((float) $outstanding, 2),
            'students_with_dues' => $fees->pluck('student_id')->unique()->count(),
            'overdue_total' => round((float) $overdue->sum(fn (StudentFee $f) => $f->dueAmount()), 2),
            'overdue_instalments' => $overdue->count(),
            'collected_this_month' => round((float) FeeCollection::query()
                ->whereBetween('collected_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->sum('total_amount'), 2),
        ];
    }
}
