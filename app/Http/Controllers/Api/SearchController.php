<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Fees\FeeCollection;
use App\Models\Hr\Employee;
use App\Models\Students\Student;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One box, three record types.
 *
 * Looking up a single student by name or roll is the most common task in a school office, and the
 * header search that promised it was a bare `<input>` with no handler at all — a dead end in the
 * most prominent position on screen.
 *
 * Results are **permission-filtered per type**, not merely branch-scoped: an accountant searching
 * for a name should find the receipt and not the colleague's personnel record. Types the caller
 * cannot read are not queried at all, so the cost scales with what they are allowed to see.
 */
class SearchController extends Controller
{
    /** Per type. Deliberately small — this is a jump-to, not a report. */
    private const LIMIT = 8;

    /** Below this a query matches most of the school and helps nobody. */
    private const MIN_LENGTH = 2;

    public function index(Request $request): JsonResponse
    {
        app(BranchContext::class)->idOrFail();

        $data = $request->validate([
            'q' => ['required', 'string', 'max:100'],
        ]);

        $term = trim($data['q']);

        if (mb_strlen($term) < self::MIN_LENGTH) {
            return ApiResponse::success([], 'Keep typing…', ['total' => 0]);
        }

        $user = $request->user();

        $results = collect()
            ->concat($user->can('students.manage') ? $this->students($term) : [])
            ->concat($user->can('hr.manage') ? $this->employees($term) : [])
            ->concat($user->can('fees.manage') ? $this->receipts($term) : []);

        return ApiResponse::success($results->values(), 'Search results.', ['total' => $results->count()]);
    }

    /** @return list<array<string, mixed>> */
    private function students(string $term): array
    {
        return Student::query()
            ->with(['currentEnrollment.classConfig.schoolClass', 'currentEnrollment.classConfig.section'])
            ->search($term)
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Student $s) => [
                'type' => 'student',
                'id' => $s->id,
                'title' => $s->name,
                'subtitle' => trim(implode(' · ', array_filter([
                    $s->student_uid,
                    $s->currentEnrollment?->classConfig?->label(),
                    $s->currentEnrollment?->roll ? 'Roll '.$s->currentEnrollment->roll : null,
                ]))),
                'url' => "/students/{$s->id}/edit",
            ])
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function employees(string $term): array
    {
        return Employee::query()
            ->with('designation')
            ->search($term)
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Employee $e) => [
                'type' => $e->employee_type === 'teacher' ? 'teacher' : 'staff',
                'id' => $e->id,
                'title' => $e->name,
                'subtitle' => trim(implode(' · ', array_filter([$e->employee_uid, $e->designation?->name]))),
                'url' => "/hr/{$e->employee_type}s/{$e->id}/edit",
            ])
            ->all();
    }

    /**
     * Receipts by number, and by the payer's name.
     *
     * Matched through the student relation rather than a denormalised copy, because "find Rahim's
     * receipt" is how the request actually arrives at the counter.
     *
     * @return list<array<string, mixed>>
     */
    private function receipts(string $term): array
    {
        return FeeCollection::query()
            ->with('student:id,name')
            ->where(fn ($q) => $q
                ->where('receipt_no', 'like', "%{$term}%")
                ->orWhereHas('student', fn ($s) => $s->where('name', 'like', "%{$term}%")))
            ->latest('collected_at')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (FeeCollection $c) => [
                'type' => 'receipt',
                'id' => $c->id,
                'title' => $c->receipt_no,
                'subtitle' => trim(implode(' · ', array_filter([
                    $c->student?->name,
                    number_format((float) $c->total_amount, 2),
                    $c->collected_at?->toDateString(),
                ]))),
                'url' => "/fees?tab=collections&receipt={$c->receipt_no}",
            ])
            ->all();
    }
}
