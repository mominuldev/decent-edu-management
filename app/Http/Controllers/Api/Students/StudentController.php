<?php

namespace App\Http\Controllers\Api\Students;

use App\Http\Controllers\Controller;
use App\Http\Resources\StudentResource;
use App\Models\Students\Enrollment;
use App\Models\Students\Student;
use App\Support\ApiResponse;
use App\Support\BranchContext;
use App\Support\Query\FieldFilter;
use App\Support\Query\Includes;
use App\Support\Students\PromotionPlanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // currentEnrollment.classConfig + guardians are needed by the existing list view (guardian
        // column); documents is genuinely optional — StudentResource already guards it with
        // relationLoaded(), it just was never made opt-in at the query level until now.
        $with = array_merge([
            'currentEnrollment.classConfig.schoolClass',
            'currentEnrollment.classConfig.section',
            'currentEnrollment.classConfig.shift',
            'guardians',
        ], Includes::resolve($request, ['documents']));
        $query = Student::query()->with($with);

        // Search
        if ($search = trim((string) $request->query('search'))) {
            $query->search($search);
        }

        // Filter by status
        if ($request->has('status')) {
            $query->where('status', $request->query('status'));
        }

        // Filter by enrollment fields (class, section, class config, roll). When an academic year
        // is given, all of these are matched against that specific year's enrollment row (a
        // student may have a different class/section per year); otherwise they're matched
        // against the student's current enrollment.
        $hasYear = $request->filled('academic_year_id');
        $enrollmentRelation = $hasYear ? 'enrollments' : 'currentEnrollment';

        if ($hasYear || $request->filled('class_config_id') || $request->filled('class_id') || $request->filled('section_id') || $request->filled('roll')) {
            $query->whereHas($enrollmentRelation, function ($q) use ($request, $hasYear) {
                if ($hasYear) {
                    $q->where('academic_year_id', $request->query('academic_year_id'));
                }

                if ($request->filled('class_config_id')) {
                    $q->where('class_config_id', $request->query('class_config_id'));
                }

                if ($request->filled('roll')) {
                    $q->where('roll', $request->query('roll'));
                }

                if ($request->filled('class_id') || $request->filled('section_id')) {
                    $q->whereHas('classConfig', function ($cq) use ($request) {
                        if ($request->filled('class_id')) {
                            $cq->where('class_id', $request->query('class_id'));
                        }

                        if ($request->filled('section_id')) {
                            $cq->where('section_id', $request->query('section_id'));
                        }
                    });
                }
            });
        }

        // Sorting
        $sort = $request->query('sort', 'name');
        $dir = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $col = ltrim($sort, '-');
        if (! in_array($col, ['name', 'student_uid', 'created_at'], true)) {
            $col = 'name';
        }
        $query->orderBy($col, $dir);

        // Pagination
        $perPage = min((int) $request->query('per_page', 25), 200);
        $students = $query->paginate($perPage);

        // `?fields=id,name,student_uid` trims the payload for pickers and mobile
        // list screens. Applied to the rendered rows, so it can never change
        // which students come back — see Support\Query\FieldFilter.
        // Rendered through the resource's own response pipeline rather than by
        // calling toArray() directly — that pipeline is what strips conditional
        // relations that weren't loaded, and skipping it blows up on them.
        $rendered = collect(StudentResource::collection($students)->response($request)->getData(true)['data'] ?? []);

        $rows = FieldFilter::apply($rendered, $request->query('fields'));

        return ApiResponse::success(
            $rows->values(),
            'Students retrieved successfully.',
            [
                'pagination' => [
                    'total' => $students->total(),
                    'per_page' => $students->perPage(),
                    'current_page' => $students->currentPage(),
                    'last_page' => $students->lastPage(),
                ],
            ]
        );
    }

    public function store(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();

        $data = $request->validate([
            'student_uid' => "required|string|unique:students,student_uid,NULL,id,branch_id,{$branchId}",
            'name' => 'required|string|max:255',
            'name_bn' => 'nullable|string|max:255',
            'sex' => 'required|in:male,female,other',
            'religion' => 'nullable|in:islam,hindu,christian,buddhist,others',
            'blood_group' => 'nullable|string|max:10',
            'dob' => 'nullable|date',
            'birth_certificate_no' => 'required|string|max:50',
            'fathers_name' => 'required|string|max:255',
            'father_nid' => 'required|string|max:50',
            'father_mobile' => 'required|string|max:20',
            'mothers_name' => 'required|string|max:255',
            'mother_nid' => 'required|string|max:50',
            'mother_mobile' => 'nullable|string|max:20',
            'photo_path' => 'nullable|string|max:500',
            'present_address' => 'nullable|string',
            'permanent_address' => 'nullable|string',
            'status' => 'in:active,transferred,left,passed_out',

            // Initial enrollment data
            'academic_year_id' => 'required|exists:academic_years,id',
            'class_config_id' => 'required|exists:class_configs,id',
            'group_id' => 'nullable|exists:groups,id',
            'category_id' => 'nullable|exists:categories,id',
            'roll' => 'required|string|max:50',

            // Guardians data
            'guardians' => 'nullable|array',
            'guardians.*.relationship' => 'required|in:father,mother,guardian,other',
            'guardians.*.name' => 'required|string|max:255',
            'guardians.*.mobile' => 'nullable|string|max:20',
            'guardians.*.email' => 'nullable|email|max:255',
            'guardians.*.address' => 'nullable|string',
            'guardians.*.occupation' => 'nullable|string|max:255',
            'guardians.*.nid' => 'nullable|string|max:50',
            'guardians.*.is_emergency_contact' => 'boolean',
        ]);

        $student = Student::create([
            'branch_id' => $branchId,
            'student_uid' => $data['student_uid'],
            'name' => $data['name'],
            'name_bn' => $data['name_bn'] ?? null,
            'sex' => $data['sex'],
            'religion' => $data['religion'] ?? null,
            'blood_group' => $data['blood_group'] ?? null,
            'dob' => $data['dob'] ?? null,
            'birth_certificate_no' => $data['birth_certificate_no'],
            'fathers_name' => $data['fathers_name'],
            'mothers_name' => $data['mothers_name'],
            'father_nid' => $data['father_nid'],
            'mother_nid' => $data['mother_nid'],
            'mobile' => $data['mobile'] ?? null,
            'father_mobile' => $data['father_mobile'] ?? null,
            'mother_mobile' => $data['mother_mobile'] ?? null,
            'photo_path' => $data['photo_path'] ?? null,
            'present_address' => $data['present_address'] ?? null,
            'permanent_address' => $data['permanent_address'] ?? null,
            'status' => $data['status'] ?? 'active',
            'created_by' => auth()->id(),
        ]);

        // Create initial enrollment
        Enrollment::create([
            'branch_id' => $branchId,
            'student_id' => $student->id,
            'academic_year_id' => $data['academic_year_id'],
            'class_config_id' => $data['class_config_id'],
            'group_id' => $data['group_id'] ?? null,
            'category_id' => $data['category_id'] ?? null,
            'roll' => $data['roll'],
            'is_current' => true,
            'enrolled_at' => now(),
            'created_by' => auth()->id(),
        ]);

        // Create guardians if provided
        if (! empty($data['guardians'])) {
            foreach ($data['guardians'] as $guardianData) {
                $student->guardians()->create([
                    'branch_id' => $branchId,
                    'relationship' => $guardianData['relationship'],
                    'name' => $guardianData['name'],
                    'mobile' => $guardianData['mobile'] ?? null,
                    'email' => $guardianData['email'] ?? null,
                    'address' => $guardianData['address'] ?? null,
                    'occupation' => $guardianData['occupation'] ?? null,
                    'nid' => $guardianData['nid'] ?? null,
                    'is_emergency_contact' => $guardianData['is_emergency_contact'] ?? false,
                    'created_by' => auth()->id(),
                ]);
            }
        }

        return ApiResponse::success(
            new StudentResource($student->load(['currentEnrollment', 'guardians'])),
            'Student created successfully.',
            status: 201
        );
    }

    public function show(int $id): JsonResponse
    {
        $student = Student::with([
            'enrollments',
            'currentEnrollment.classConfig.schoolClass',
            'currentEnrollment.classConfig.section',
            'currentEnrollment.classConfig.shift',
            'guardians',
            'documents',
        ])->findOrFail($id);

        return ApiResponse::success(
            new StudentResource($student),
            'Student retrieved successfully.'
        );
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $student = Student::findOrFail($id);

        $data = $request->validate([
            'student_uid' => "sometimes|required|string|unique:students,student_uid,{$id},id,branch_id,{$branchId}",
            'name' => 'sometimes|required|string|max:255',
            'name_bn' => 'nullable|string|max:255',
            'sex' => 'sometimes|required|in:male,female,other',
            'religion' => 'nullable|in:islam,hindu,christian,buddhist,others',
            'blood_group' => 'nullable|string|max:10',
            'dob' => 'nullable|date',
            'birth_certificate_no' => 'sometimes|required|string|max:50',
            'fathers_name' => 'sometimes|required|string|max:255',
            'father_nid' => 'sometimes|required|string|max:50',
            'father_mobile' => 'sometimes|required|string|max:20',
            'mothers_name' => 'sometimes|required|string|max:255',
            'mother_nid' => 'sometimes|required|string|max:50',
            'mother_mobile' => 'nullable|string|max:20',
            'photo_path' => 'nullable|string|max:500',
            'present_address' => 'nullable|string',
            'permanent_address' => 'nullable|string',
            'status' => 'in:active,transferred,left,passed_out',
        ]);

        $student->update($data + ['updated_by' => auth()->id()]);

        return ApiResponse::success(
            new StudentResource($student->fresh(['currentEnrollment.classConfig', 'guardians'])),
            'Student updated successfully.'
        );
    }

    public function destroy(int $id): JsonResponse
    {
        $student = Student::findOrFail($id);
        $student->delete();

        return ApiResponse::success(null, 'Student deleted successfully.');
    }

    /**
     * Bulk register students
     */
    public function bulkRegister(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();

        $data = $request->validate([
            'academic_year_id' => 'required|exists:academic_years,id',
            'class_config_id' => 'required|exists:class_configs,id',
            'students' => 'required|array|max:100',
            'students.*.student_uid' => "required|string|unique:students,student_uid,NULL,id,branch_id,{$branchId}",
            'students.*.name' => 'required|string|max:255',
            'students.*.sex' => 'required|in:male,female,other',
            'students.*.fathers_name' => 'required|string|max:255',
            'students.*.mothers_name' => 'required|string|max:255',
            'students.*.birth_certificate_no' => 'nullable|string|max:50',
            'students.*.father_nid' => 'nullable|string|max:50',
            'students.*.mother_nid' => 'nullable|string|max:50',
            'students.*.roll' => 'required|string|max:50',
            'students.*.mobile' => 'nullable|string|max:20',
        ]);

        $created = [];
        $failed = [];

        foreach ($data['students'] as $index => $studentData) {
            try {
                $student = Student::create([
                    'branch_id' => $branchId,
                    'student_uid' => $studentData['student_uid'],
                    'name' => $studentData['name'],
                    'sex' => $studentData['sex'],
                    'fathers_name' => $studentData['fathers_name'],
                    'mothers_name' => $studentData['mothers_name'],
                    'birth_certificate_no' => $studentData['birth_certificate_no'] ?? null,
                    'father_nid' => $studentData['father_nid'] ?? null,
                    'mother_nid' => $studentData['mother_nid'] ?? null,
                    'mobile' => $studentData['mobile'] ?? null,
                    'status' => 'active',
                    'created_by' => auth()->id(),
                ]);

                Enrollment::create([
                    'branch_id' => $branchId,
                    'student_id' => $student->id,
                    'academic_year_id' => $data['academic_year_id'],
                    'class_config_id' => $data['class_config_id'],
                    'roll' => $studentData['roll'],
                    'is_current' => true,
                    'enrolled_at' => now(),
                    'created_by' => auth()->id(),
                ]);

                $created[] = ['index' => $index, 'student_uid' => $student->student_uid, 'id' => $student->id];
            } catch (\Exception $e) {
                $failed[] = ['index' => $index, 'student_uid' => $studentData['student_uid'], 'error' => $e->getMessage()];
            }
        }

        return ApiResponse::success([
            'created' => $created,
            'failed' => $failed,
            'summary' => [
                'total' => count($data['students']),
                'created_count' => count($created),
                'failed_count' => count($failed),
            ],
        ], 'Bulk registration completed.');
    }

    /**
     * Migrate students (promote/push-back)
     */
    /**
     * Review step: what would happen to every student in the class, including who would be
     * left behind and why. Writes nothing.
     */
    public function migratePreview(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $this->migrationRules($request, $branchId);

        return ApiResponse::success(
            (new PromotionPlanner($branchId))->plan(
                $data['from_academic_year_id'],
                $data['to_academic_year_id'],
                $data['class_config_id'],
                $data['repeat_student_ids'] ?? [],
            ),
            'Promotion preview generated.',
        );
    }

    /**
     * Roll a class into the next session. Year rollover is a once-a-year, hard-to-undo
     * operation, so the client is expected to show migratePreview() first.
     */
    public function migrate(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->idOrFail();
        $data = $this->migrationRules($request, $branchId);

        $result = (new PromotionPlanner($branchId))->apply(
            $data['from_academic_year_id'],
            $data['to_academic_year_id'],
            $data['class_config_id'],
            $data['repeat_student_ids'] ?? [],
            auth()->id(),
        );

        $message = "{$result['promoted']} promoted, {$result['graduated']} graduated, {$result['repeated']} held back.";
        if ($result['blocked'] > 0) {
            $message .= " {$result['blocked']} skipped — see the preview for details.";
        }

        return ApiResponse::success($result, $message);
    }

    private function migrationRules(Request $request, int $branchId): array
    {
        return $request->validate([
            'from_academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('branch_id', $branchId)],
            'to_academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('branch_id', $branchId)],
            'class_config_id' => ['required', 'integer', Rule::exists('class_configs', 'id')->where('branch_id', $branchId)],
            'repeat_student_ids' => ['nullable', 'array'],
            'repeat_student_ids.*' => ['integer', Rule::exists('students', 'id')->where('branch_id', $branchId)],
        ]);
    }
}
