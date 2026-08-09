<?php

namespace App\Support\Students;

use App\Models\Academic\ClassConfig;
use App\Models\Academic\SchoolClass;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use Illuminate\Support\Facades\DB;

/**
 * Year rollover: moves a class's students into the next academic year.
 *
 * The class ladder is `classes.serial` — the next class is the one with the next serial up,
 * and students in the highest-serial class graduate instead of moving. Within a class the
 * student keeps their shift and section, so Class 6 / Morning / A becomes Class 7 / Morning / A;
 * if the destination has no matching class_config the student is reported as blocked rather
 * than silently dropped somewhere else.
 *
 * Planning and applying share one method so the review step cannot disagree with what the
 * confirm step actually does.
 */
class PromotionPlanner
{
    public const PROMOTE = 'promote';

    public const GRADUATE = 'graduate';

    public const REPEAT = 'repeat';

    public const BLOCKED = 'blocked';

    public function __construct(private readonly int $branchId) {}

    /**
     * Work out what would happen to every current student in the source class.
     *
     * @param  list<int>  $repeatStudentIds  Students held back a year instead of promoted.
     * @return array{rows: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function plan(int $fromYearId, int $toYearId, int $classConfigId, array $repeatStudentIds = []): array
    {
        $source = ClassConfig::with(['schoolClass', 'shift', 'section'])->findOrFail($classConfigId);
        $repeat = array_flip($repeatStudentIds);

        $target = $this->nextClassConfig($source);
        $isFinalYear = $this->nextClass($source->schoolClass) === null;

        $enrollments = Enrollment::with('student')
            ->where('academic_year_id', $fromYearId)
            ->where('class_config_id', $classConfigId)
            ->current()
            ->get()
            ->sortBy('roll');

        $alreadyMoved = Enrollment::where('academic_year_id', $toYearId)
            ->whereIn('student_id', $enrollments->pluck('student_id'))
            ->pluck('student_id')
            ->flip();

        $rows = [];

        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student;

            $row = [
                'student_id' => $enrollment->student_id,
                'name' => $student?->name,
                'student_uid' => $student?->student_uid,
                'roll' => $enrollment->roll,
                'from_class' => $source->label(),
                'to_class' => null,
                'action' => null,
                'reason' => null,
            ];

            if ($alreadyMoved->has($enrollment->student_id)) {
                // array_merge, not +: the union operator keeps the left side's existing
                // null 'action' key instead of overwriting it.
                $rows[] = array_merge($row, ['action' => self::BLOCKED, 'reason' => 'Already enrolled in the target session.']);

                continue;
            }

            if ($student && $student->status !== 'active') {
                $rows[] = array_merge($row, ['action' => self::BLOCKED, 'reason' => "Student is {$student->status}, not active."]);

                continue;
            }

            if (isset($repeat[$enrollment->student_id])) {
                $rows[] = array_merge($row, [
                    'action' => self::REPEAT,
                    'to_class' => $source->label(),
                    'reason' => 'Held back — repeats this class next session.',
                ]);

                continue;
            }

            if ($isFinalYear) {
                $rows[] = array_merge($row, [
                    'action' => self::GRADUATE,
                    'reason' => 'Final class in the ladder — the student graduates.',
                ]);

                continue;
            }

            if ($target === null) {
                $rows[] = array_merge($row, [
                    'action' => self::BLOCKED,
                    'reason' => 'The next class has no matching shift and section. Create it first.',
                ]);

                continue;
            }

            $rows[] = array_merge($row, ['action' => self::PROMOTE, 'to_class' => $target->label()]);
        }

        $counts = collect($rows)->countBy('action');

        return [
            'rows' => $rows,
            'summary' => [
                'total' => count($rows),
                'promote' => $counts[self::PROMOTE] ?? 0,
                'repeat' => $counts[self::REPEAT] ?? 0,
                'graduate' => $counts[self::GRADUATE] ?? 0,
                'blocked' => $counts[self::BLOCKED] ?? 0,
            ],
        ];
    }

    /**
     * Apply the plan. Blocked students are left untouched, so a partly-blocked class can be
     * rolled over now and the stragglers dealt with afterwards.
     *
     * @return array{promoted: int, repeated: int, graduated: int, blocked: int}
     */
    public function apply(int $fromYearId, int $toYearId, int $classConfigId, array $repeatStudentIds = [], ?int $userId = null): array
    {
        abort_if($fromYearId === $toYearId, 422, 'The target session must be different from the source session.');

        $plan = $this->plan($fromYearId, $toYearId, $classConfigId, $repeatStudentIds);
        $source = ClassConfig::with('schoolClass')->findOrFail($classConfigId);
        $target = $this->nextClassConfig($source);

        $promoted = $repeated = $graduated = 0;

        DB::transaction(function () use ($plan, $fromYearId, $toYearId, $source, $target, $userId, &$promoted, &$repeated, &$graduated) {
            foreach ($plan['rows'] as $row) {
                $studentId = $row['student_id'];

                switch ($row['action']) {
                    case self::PROMOTE:
                        $this->enrol($studentId, $toYearId, $target->id, $row['roll'], $userId);
                        $this->closeCurrent($studentId, $fromYearId);
                        $promoted++;
                        break;

                    case self::REPEAT:
                        $this->enrol($studentId, $toYearId, $source->id, $row['roll'], $userId);
                        $this->closeCurrent($studentId, $fromYearId);
                        $repeated++;
                        break;

                    case self::GRADUATE:
                        $this->closeCurrent($studentId, $fromYearId);
                        Student::whereKey($studentId)->update(['status' => 'passed_out']);
                        $graduated++;
                        break;
                }
            }
        });

        return [
            'promoted' => $promoted,
            'repeated' => $repeated,
            'graduated' => $graduated,
            'blocked' => $plan['summary']['blocked'],
        ];
    }

    /**
     * Roll number collisions are resolved by appending a suffix rather than failing the whole
     * batch — a clash means two sections merged, which an office can fix afterwards, and is
     * not a reason to block a year rollover.
     */
    private function enrol(int $studentId, int $yearId, int $classConfigId, string $roll, ?int $userId): void
    {
        $taken = Enrollment::where('academic_year_id', $yearId)
            ->where('class_config_id', $classConfigId)
            ->where('roll', $roll)
            ->exists();

        if ($taken) {
            $roll = $roll.'-'.$studentId;
        }

        Enrollment::create([
            'branch_id' => $this->branchId,
            'student_id' => $studentId,
            'academic_year_id' => $yearId,
            'class_config_id' => $classConfigId,
            'roll' => $roll,
            'is_current' => true,
            'enrolled_at' => now(),
            'created_by' => $userId,
        ]);
    }

    private function closeCurrent(int $studentId, int $fromYearId): void
    {
        Enrollment::where('student_id', $studentId)
            ->where('academic_year_id', $fromYearId)
            ->update(['is_current' => false, 'left_at' => now()]);
    }

    /** The class one step up the ladder, or null if this is the final class. */
    private function nextClass(?SchoolClass $class): ?SchoolClass
    {
        if ($class === null) {
            return null;
        }

        return SchoolClass::where('status', true)
            ->where(fn ($q) => $q->where('serial', '>', $class->serial)
                ->orWhere(fn ($q2) => $q2->where('serial', $class->serial)->where('id', '>', $class->id)))
            ->orderBy('serial')->orderBy('id')
            ->first();
    }

    /** Same shift and section, one class up. Null when that combination does not exist. */
    private function nextClassConfig(ClassConfig $source): ?ClassConfig
    {
        $nextClass = $this->nextClass($source->schoolClass);

        if ($nextClass === null) {
            return null;
        }

        return ClassConfig::with(['schoolClass', 'shift', 'section'])
            ->where('class_id', $nextClass->id)
            ->where('shift_id', $source->shift_id)
            ->where('section_id', $source->section_id)
            ->first();
    }
}
