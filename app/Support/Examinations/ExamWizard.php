<?php

namespace App\Support\Examinations;

use App\Models\Academic\ClassConfig;
use App\Models\Academic\Subject;
use App\Models\Examinations\Exam;
use App\Models\Examinations\MarkConfig;
use App\Models\Fees\FeeHead;
use App\Models\Fees\FeeSubHead;
use App\Models\Fees\StudentFee;
use App\Models\Students\Enrollment;
use Illuminate\Support\Facades\DB;

/**
 * Creates an exam and every mark component it needs in one step.
 *
 * Without this, setting up a term exam means creating the exam, then walking Mark Config
 * once per class to add the same components by hand. The wizard fans one definition out
 * across the selected classes and subjects, and can optionally bill an exam fee and add an
 * attendance-derived component at the same time.
 */
class ExamWizard
{
    public function __construct(private readonly int $branchId) {}

    /**
     * Describe what would be created, without writing anything. Drives the review step.
     *
     * @return array{classes: list<array<string, mixed>>, component_count: int, student_count: int}
     */
    public function preview(array $data): array
    {
        $classConfigs = $this->classConfigs($data['class_config_ids']);
        $subjects = Subject::whereIn('id', $data['subject_ids'])->orderBy('serial')->get();

        $componentsPerClass = $subjects->count() + (empty($data['attendance']) ? 0 : 1);

        $classes = $classConfigs->map(fn (ClassConfig $c) => [
            'class_config_id' => $c->id,
            'label' => $c->label(),
            'component_count' => $componentsPerClass,
            'subjects' => $subjects->pluck('name')->all(),
            'student_count' => $this->studentIds($c->id, $data['group_id'] ?? null)->count(),
        ])->values();

        return [
            'classes' => $classes->all(),
            'component_count' => $componentsPerClass * $classConfigs->count(),
            'student_count' => (int) $classes->sum('student_count'),
        ];
    }

    /**
     * @return array{exam: Exam, components_created: int, fees_created: int}
     */
    public function create(array $data, ?int $userId = null): array
    {
        $classConfigs = $this->classConfigs($data['class_config_ids']);
        $subjects = Subject::whereIn('id', $data['subject_ids'])->orderBy('serial')->get();

        return DB::transaction(function () use ($data, $classConfigs, $subjects, $userId) {
            $exam = Exam::create([
                'branch_id' => $this->branchId,
                'name' => $data['name'],
                'name_bn' => $data['name_bn'] ?? null,
                'type' => $data['type'],
                'status' => true,
                'created_by' => $userId,
            ]);

            $components = 0;

            foreach ($classConfigs as $classConfig) {
                foreach ($subjects as $index => $subject) {
                    MarkConfig::create([
                        'branch_id' => $this->branchId,
                        'class_config_id' => $classConfig->id,
                        'group_id' => $data['group_id'] ?? null,
                        'exam_id' => $exam->id,
                        'subject_id' => $subject->id,
                        'short_code_id' => $data['short_code_id'],
                        'total_marks' => $data['total_marks'],
                        'pass_mark' => $data['pass_mark'],
                        'serial' => $index,
                        'status' => true,
                        'source' => 'manual',
                        'created_by' => $userId,
                    ]);
                    $components++;
                }

                if (! empty($data['attendance'])) {
                    $components += $this->createAttendanceComponent($exam, $classConfig, $data, $subjects, $userId);
                }
            }

            $feesCreated = empty($data['fee'])
                ? 0
                : $this->billExamFee($exam, $classConfigs, $data, $userId);

            return ['exam' => $exam, 'components_created' => $components, 'fees_created' => $feesCreated];
        });
    }

    /**
     * One extra component per class carrying the attendance mark. It hangs off a subject
     * like any other component so the existing result pipeline sums it without special
     * cases; the caller picks which subject it belongs to.
     */
    private function createAttendanceComponent(Exam $exam, ClassConfig $classConfig, array $data, $subjects, ?int $userId): int
    {
        $attendance = $data['attendance'];
        $subjectId = $attendance['subject_id'] ?? $subjects->first()?->id;

        if ($subjectId === null) {
            return 0;
        }

        MarkConfig::create([
            'branch_id' => $this->branchId,
            'class_config_id' => $classConfig->id,
            'group_id' => $data['group_id'] ?? null,
            'exam_id' => $exam->id,
            'subject_id' => $subjectId,
            'short_code_id' => $attendance['short_code_id'],
            'total_marks' => $attendance['total_marks'],
            'pass_mark' => 0, // an attendance component is never independently failed
            'serial' => 900,
            'status' => true,
            'source' => 'attendance',
            'attendance_from' => $attendance['from'],
            'attendance_to' => $attendance['to'],
            'created_by' => $userId,
        ]);

        return 1;
    }

    /**
     * Charge the exam fee to every currently-enrolled student in scope.
     *
     * Idempotent by construction: student_fees is unique on
     * (student, fee_sub_head, academic_year), so a student already billed for this exam is
     * skipped rather than double-charged.
     */
    private function billExamFee(Exam $exam, $classConfigs, array $data, ?int $userId): int
    {
        $fee = $data['fee'];

        $head = FeeHead::firstOrCreate(
            ['branch_id' => $this->branchId, 'name' => 'Exam Fee'],
            ['serial' => 90, 'status' => true],
        );

        $subHead = FeeSubHead::firstOrCreate(
            ['branch_id' => $this->branchId, 'fee_head_id' => $head->id, 'name' => $exam->name],
            ['serial' => 0, 'status' => true],
        );

        $created = 0;

        foreach ($classConfigs as $classConfig) {
            foreach ($this->studentIds($classConfig->id, $data['group_id'] ?? null) as $studentId) {
                $row = StudentFee::firstOrCreate(
                    [
                        'student_id' => $studentId,
                        'fee_sub_head_id' => $subHead->id,
                        'academic_year_id' => $fee['academic_year_id'],
                    ],
                    [
                        'branch_id' => $this->branchId,
                        'class_config_id' => $classConfig->id,
                        'payable_amount' => $fee['amount'],
                        'due_date' => $fee['due_date'],
                        'status' => 'due',
                    ],
                );

                if ($row->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        return $created;
    }

    private function classConfigs(array $ids)
    {
        return ClassConfig::whereIn('id', $ids)->get();
    }

    private function studentIds(int $classConfigId, ?int $groupId)
    {
        return Enrollment::where('class_config_id', $classConfigId)
            ->when($groupId, fn ($q) => $q->where('group_id', $groupId))
            ->current()
            ->pluck('student_id');
    }
}
