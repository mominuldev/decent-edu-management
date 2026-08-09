<?php

namespace App\Http\Controllers\Api\Portal;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Portal\PortalAccount;
use App\Models\Students\Enrollment;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use App\Support\PortalContext;
use Illuminate\Http\JsonResponse;

class ProfileController extends Controller
{
    public function show(): JsonResponse
    {
        $portal = app(PortalContext::class);
        $branchId = app(BranchContext::class)->idOrFail();
        $studentId = $portal->studentId();

        $student = Student::findOrFail($studentId);

        $enrollment = Enrollment::with(['classConfig.schoolClass', 'classConfig.section', 'classConfig.shift', 'academicYear', 'group'])
            ->where('student_id', $studentId)
            ->where('is_current', true)
            ->first();

        return ApiResponse::success([
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'name_bn' => $student->name_bn,
                'student_uid' => $student->student_uid,
                'photo_path' => $student->photo_path,
                'sex' => $student->sex,
                'dob' => $student->dob?->toDateString(),
                'blood_group' => $student->blood_group,
                'fathers_name' => $student->fathers_name,
                'mothers_name' => $student->mothers_name,
                'mobile' => $student->mobile,
                'present_address' => $student->present_address,
                'status' => $student->status,
            ],
            'enrollment' => $enrollment ? [
                'academic_year' => $enrollment->academicYear?->name,
                'class_config_id' => $enrollment->class_config_id,
                'class_label' => $enrollment->classConfig?->label(),
                'group' => $enrollment->group?->name,
                'roll' => $enrollment->roll,
            ] : null,
            'guardians' => Guardian::where('student_id', $studentId)->get()->map(fn (Guardian $g) => [
                'name' => $g->name,
                'relationship' => $g->relationship,
                'mobile' => $g->mobile,
                'is_emergency_contact' => $g->is_emergency_contact,
            ]),
            'branch' => ['name' => Branch::find($branchId)?->name],
            // Everyone this login may view, so the UI can offer a switcher for siblings.
            'linked_students' => $portal->accounts()->map(fn (PortalAccount $a) => [
                'student_id' => $a->student_id,
                'name' => $a->student?->name,
                'student_uid' => $a->student?->student_uid,
                'relation' => $a->relation,
                'active' => $a->student_id === $studentId,
            ])->values(),
        ], 'Profile retrieved.');
    }
}
