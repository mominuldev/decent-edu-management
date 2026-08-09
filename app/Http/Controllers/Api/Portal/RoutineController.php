<?php

namespace App\Http\Controllers\Api\Portal;

use App\Http\Controllers\Controller;
use App\Models\Examinations\ExamRoutine;
use App\Models\Routines\ClassRoutine;
use App\Models\Routines\Period;
use App\Models\Students\Enrollment;
use App\Support\ApiResponse;
use App\Support\PortalContext;
use Illuminate\Http\JsonResponse;

/**
 * The class timetable and upcoming exam dates for the scoped student's own class. The class is
 * read from their current enrollment — never from a request parameter — so this cannot be pointed
 * at another class to enumerate its teachers.
 */
class RoutineController extends Controller
{
    public function index(): JsonResponse
    {
        $studentId = app(PortalContext::class)->studentId();

        $enrollment = Enrollment::with('classConfig.schoolClass', 'classConfig.section', 'classConfig.shift')
            ->where('student_id', $studentId)
            ->where('is_current', true)
            ->first();

        if (! $enrollment?->class_config_id) {
            return ApiResponse::success(['class_label' => null, 'periods' => [], 'entries' => [], 'exams' => []],
                'No current enrollment, so there is no routine to show.');
        }

        $routines = ClassRoutine::with(['subject:id,name', 'employee:id,name', 'period:id,name,start_time,end_time,serial'])
            ->where('class_config_id', $enrollment->class_config_id)
            ->where('status', true)
            ->get();

        $periods = Period::orderBy('serial')->get()
            ->map(fn (Period $p) => ['id' => $p->id, 'name' => $p->name, 'start_time' => $p->start_time, 'end_time' => $p->end_time]);

        $exams = ExamRoutine::with(['exam:id,name', 'subject:id,name'])
            ->where('class_config_id', $enrollment->class_config_id)
            ->whereDate('exam_date', '>=', now()->subDays(7)->toDateString())
            ->orderBy('exam_date')
            ->get()
            ->map(fn (ExamRoutine $r) => [
                'exam' => $r->exam?->name,
                'subject' => $r->subject?->name,
                'date' => $r->exam_date?->toDateString(),
                'start_time' => $r->start_time,
                'end_time' => $r->end_time,
            ]);

        return ApiResponse::success([
            'class_label' => $enrollment->classConfig?->label(),
            'periods' => $periods->values(),
            'entries' => $routines->map(fn (ClassRoutine $r) => [
                'day_of_week' => $r->day_of_week,
                'period_id' => $r->period_id,
                'subject' => $r->subject?->name,
                'teacher' => $r->employee?->name,
                'room' => $r->room,
            ])->values(),
            'exams' => $exams->values(),
        ], 'Routine retrieved.');
    }
}
