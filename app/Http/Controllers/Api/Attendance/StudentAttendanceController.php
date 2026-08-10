<?php

namespace App\Http\Controllers\Api\Attendance;

use App\Http\Controllers\Controller;
use App\Jobs\SendAbsenteeAttendanceNotice;
use App\Models\Attendance\StudentAttendance;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use App\Policies\TeachingPolicy;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentAttendanceController extends Controller
{
    private const STATUSES = ['present', 'absent', 'late', 'leave', 'half_day'];

    /** The class roster for a date, with each student's attendance (default "present" if unmarked). */
    public function index(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate([
            'class_config_id' => ['required', 'integer', Rule::exists('class_configs', 'id')->where('branch_id', $branchId)],
            'date' => ['required', 'date'],
        ]);

        $enrollments = Enrollment::with('student')
            ->where('class_config_id', $data['class_config_id'])
            ->current()
            ->get()
            ->sortBy('roll');

        $attendances = StudentAttendance::where('class_config_id', $data['class_config_id'])
            ->where('date', $data['date'])
            ->get()
            ->keyBy('student_id');

        $rows = $enrollments->map(function (Enrollment $e) use ($attendances) {
            $att = $attendances->get($e->student_id);

            return [
                'student_id' => $e->student_id,
                'enrollment_id' => $e->id,
                'roll' => $e->roll,
                'name' => $e->student?->name,
                'name_bn' => $e->student?->name_bn,
                'photo_path' => $e->student?->photo_path,
                'attendance_id' => $att?->id,
                'status' => $att?->status ?? 'present',
                'remarks' => $att?->remarks,
            ];
        })->values();

        return ApiResponse::success($rows, 'Roster retrieved.');
    }

    /**
     * Bulk take/update attendance for a whole class on one date.
     *
     * The most frequent write in the system — every class, every day. It used to run an enrolment
     * lookup, an existing-row lookup and an `updateOrCreate` per student: about 180 queries for a
     * class of 60, with no transaction around them. A failure at student 40 left the register half
     * saved, with nothing to say where it stopped, and the absentee-SMS logic then compared against
     * inconsistent prior state on the retry.
     *
     * Now: two reads, one upsert, one transaction.
     */
    public function take(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate([
            'class_config_id' => ['required', 'integer', Rule::exists('class_configs', 'id')->where('branch_id', $branchId)],
            'date' => ['required', 'date'],
            // Capped: a register is one class, and an uncapped array is a denial-of-service shape.
            'entries' => ['required', 'array', 'min:1', 'max:300'],
            // Deliberately not `Rule::exists` — that runs a SELECT per array element, so a class of
            // 60 spent 60 queries proving the students exist before any work began. Checked in one
            // query below instead.
            'entries.*.student_id' => ['required', 'integer'],
            'entries.*.status' => ['required', Rule::in(self::STATUSES)],
            'entries.*.remarks' => ['nullable', 'string', 'max:500'],
        ]);

        // `attendance.manage` says this user may take a register; it cannot say *whose*. A teacher
        // is narrowed to the classes they are class teacher of.
        abort_unless(
            app(TeachingPolicy::class)->takeAttendance($request->user(), (int) $data['class_config_id']),
            403,
            'You can only take attendance for classes you are the class teacher of.',
        );

        $date = $data['date'];
        $studentIds = collect($data['entries'])->pluck('student_id');

        $this->assertStudentsBelongToBranch($data['entries']);

        $enrollments = Enrollment::whereIn('student_id', $studentIds)
            ->where('class_config_id', $data['class_config_id'])
            ->current()
            ->pluck('id', 'student_id');

        // Prior status per student, to decide who has *become* absent. Read before the write, and
        // including trashed rows, because the unique key counts them and a resurrected row is an
        // update rather than the new absence it would otherwise look like.
        $previous = StudentAttendance::withTrashed()
            ->whereIn('student_id', $studentIds)
            ->where('date', $date)
            ->pluck('status', 'student_id');

        $userId = auth()->id();
        $rows = [];
        $newlyAbsentStudents = [];

        foreach ($data['entries'] as $entry) {
            $studentId = (int) $entry['student_id'];

            $rows[] = [
                'branch_id' => $branchId,
                'student_id' => $studentId,
                'enrollment_id' => $enrollments->get($studentId),
                'class_config_id' => $data['class_config_id'],
                'date' => $date,
                'status' => $entry['status'],
                'remarks' => $entry['remarks'] ?? null,
                'marked_by' => $userId,
                'source' => 'manual',
                'deleted_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if ($entry['status'] === 'absent' && $previous->get($studentId) !== 'absent') {
                $newlyAbsentStudents[] = $studentId;
            }
        }

        DB::transaction(function () use ($rows) {
            foreach (array_chunk($rows, 200) as $chunk) {
                StudentAttendance::upsert(
                    $chunk,
                    ['branch_id', 'student_id', 'date'],
                    ['enrollment_id', 'class_config_id', 'status', 'remarks', 'marked_by', 'source', 'deleted_at', 'updated_at'],
                );
            }
        });

        // Dispatched after commit, so a notice can never describe an absence that rolled back.
        if ($newlyAbsentStudents !== []) {
            StudentAttendance::whereIn('student_id', $newlyAbsentStudents)
                ->where('date', $date)
                ->pluck('id')
                ->each(fn (int $id) => SendAbsenteeAttendanceNotice::dispatch($id));
        }

        return ApiResponse::success(null, 'Attendance saved.');
    }

    /**
     * One membership check for the whole register, reported per entry.
     *
     * The branch scope on Student is what makes this a tenancy check and not merely an existence
     * one. Failures are keyed `entries.{i}.student_id` — the same shape the per-entry `exists` rule
     * produced, because a client should not have to care that the check moved for speed.
     *
     * @param  list<array{student_id: int|string}>  $entries
     */
    private function assertStudentsBelongToBranch(array $entries): void
    {
        $ids = collect($entries)->pluck('student_id')->map(fn ($id) => (int) $id);
        $known = Student::whereIn('id', $ids->unique())->pluck('id')->flip();

        $errors = [];
        foreach ($ids as $i => $id) {
            if (! $known->has($id)) {
                $errors["entries.{$i}.student_id"] = ['The selected student is invalid.'];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $attendance = StudentAttendance::findOrFail($id);
        $data = $request->validate([
            'status' => ['required', Rule::in(self::STATUSES)],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $wasAbsent = $attendance->status === 'absent';
        $attendance->update($data + ['marked_by' => auth()->id()]);

        if (! $wasAbsent && $attendance->status === 'absent') {
            SendAbsenteeAttendanceNotice::dispatch($attendance->id);
        }

        return ApiResponse::success(['id' => $attendance->id, 'status' => $attendance->status, 'remarks' => $attendance->remarks], 'Updated.');
    }

    /** Per-student attendance totals for a class over a date range. */
    public function report(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $request->validate([
            'class_config_id' => ['required', 'integer', Rule::exists('class_configs', 'id')->where('branch_id', $branchId)],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);

        $rows = StudentAttendance::with('student')
            ->where('class_config_id', $data['class_config_id'])
            ->whereBetween('date', [$data['from'], $data['to']])
            ->get()
            ->groupBy('student_id')
            ->map(function ($records) {
                $student = $records->first()->student;

                return [
                    'student_id' => $student?->id,
                    'name' => $student?->name,
                    'present' => $records->where('status', 'present')->count(),
                    'absent' => $records->where('status', 'absent')->count(),
                    'late' => $records->where('status', 'late')->count(),
                    'leave' => $records->where('status', 'leave')->count(),
                    'half_day' => $records->where('status', 'half_day')->count(),
                    'total_days' => $records->count(),
                ];
            })
            ->values();

        return ApiResponse::success($rows, 'Report generated.');
    }
}
