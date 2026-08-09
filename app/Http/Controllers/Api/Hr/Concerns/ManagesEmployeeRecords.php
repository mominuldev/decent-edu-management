<?php

namespace App\Http\Controllers\Api\Hr\Concerns;

use App\Models\Hr\Employee;
use App\Models\Hr\SubjectTeacher;
use App\Support\BranchContext;
use Illuminate\Http\Request;

/**
 * Shared create/update behaviour for the two employee-facing resources (Teachers and Staff).
 * Both write the same `employees` table and differ only in employee_type and which fields
 * they accept — so the rules and persistence live here once rather than in each controller.
 */
trait ManagesEmployeeRecords
{
    /** The employee_type this controller owns. */
    abstract protected function employeeType(): string;

    /** Human label used in response messages ("Teacher created successfully."). */
    abstract protected function label(): string;

    /** Teachers carry academic fields and subject assignments; staff do not. */
    protected function isTeacherResource(): bool
    {
        return $this->employeeType() === 'teacher';
    }

    /**
     * @param  int|null  $ignoreId  Employee being updated, so its own uid doesn't clash with itself.
     */
    protected function rules(int $branchId, ?int $ignoreId = null): array
    {
        $required = $ignoreId === null ? 'required' : 'sometimes|required';
        $uidIgnore = $ignoreId ?? 'NULL';

        $rules = [
            'employee_uid' => "{$required}|string|unique:employees,employee_uid,{$uidIgnore},id,branch_id,{$branchId}",
            'name' => "{$required}|string|max:255",
            'name_bn' => 'nullable|string|max:255',
            'designation_id' => "{$required}|exists:designations,id",
            'hr_section_id' => 'nullable|exists:hr_sections,id',
            'sex' => "{$required}|in:male,female,other",
            'religion' => 'nullable|string|max:100',
            'blood_group' => 'nullable|string|max:10',
            'dob' => 'nullable|date',
            'mobile' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'nid' => 'nullable|string|max:50',
            'photo_path' => 'nullable|string|max:500',
            'present_address' => 'nullable|string',
            'permanent_address' => 'nullable|string',
            'joining_date' => "{$required}|date",
            'leaving_date' => 'nullable|date|after_or_equal:joining_date',
            'employment_type' => 'sometimes|in:permanent,contract,temporary',
            'monthly_salary' => 'nullable|numeric|min:0',
            'qualifications' => 'nullable|array',
        ];

        if ($ignoreId !== null) {
            $rules['status'] = 'sometimes|in:active,resigned,terminated,retired';
        }

        if ($this->isTeacherResource()) {
            $rules += [
                'education' => 'nullable|string|max:255',
                'is_department_head' => 'sometimes|boolean',
                'subject_assignments' => 'nullable|array',
                'subject_assignments.*.subject_id' => 'required|exists:subjects,id',
                'subject_assignments.*.class_config_id' => 'required|exists:class_configs,id',
            ];
        }

        return $rules;
    }

    protected function createEmployee(array $data, int $branchId): Employee
    {
        $employee = Employee::create(
            collect($data)->except('subject_assignments')->all() + [
                'branch_id' => $branchId,
                'employee_type' => $this->employeeType(),
                'employment_type' => $data['employment_type'] ?? 'permanent',
                'status' => 'active',
                'created_by' => auth()->id(),
            ]
        );

        if ($this->isTeacherResource() && ! empty($data['subject_assignments'])) {
            $this->syncAssignments($employee, $data['subject_assignments'], $branchId, replace: false);
        }

        return $employee;
    }

    protected function updateEmployee(Employee $employee, array $data, int $branchId): Employee
    {
        $employee->update(
            collect($data)->except('subject_assignments')->all() + ['updated_by' => auth()->id()]
        );

        // Only touch assignments when the key is present: omitting it means "leave them alone",
        // sending an empty array means "remove them all".
        if ($this->isTeacherResource() && array_key_exists('subject_assignments', $data)) {
            $this->syncAssignments($employee, $data['subject_assignments'] ?? [], $branchId, replace: true);
        }

        return $employee;
    }

    private function syncAssignments(Employee $employee, array $assignments, int $branchId, bool $replace): void
    {
        if ($replace) {
            $employee->subjectTeachers()->forceDelete();
        }

        collect($assignments)
            ->unique(fn (array $a) => $a['subject_id'].'-'.$a['class_config_id'])
            ->each(fn (array $a) => SubjectTeacher::withTrashed()->updateOrCreate(
                [
                    'employee_id' => $employee->id,
                    'subject_id' => $a['subject_id'],
                    'class_config_id' => $a['class_config_id'],
                ],
                [
                    'branch_id' => $branchId,
                    'is_active' => true,
                    'deleted_at' => null,
                    'created_by' => auth()->id(),
                ],
            ));
    }

    /** Relations every single-record response loads. */
    protected function detailRelations(): array
    {
        return $this->isTeacherResource()
            ? ['designation', 'hrSection', 'subjectTeachers.subject', 'subjectTeachers.classConfig']
            : ['designation', 'hrSection'];
    }

    protected function branchId(): int
    {
        return app(BranchContext::class)->idOrFail();
    }

    /** Shared list filters, so Teachers and Staff behave identically where they overlap. */
    protected function applyFilters($query, Request $request)
    {
        if ($search = trim((string) $request->query('search'))) {
            $query->search($search);
        }

        $status = $request->query('status', 'active');
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        foreach (['designation_id', 'hr_section_id', 'employment_type'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->query($filter));
            }
        }

        $sort = $request->query('sort', 'name');
        $dir = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $col = ltrim($sort, '-');
        if (! in_array($col, ['name', 'employee_uid', 'joining_date', 'created_at'], true)) {
            $col = 'name';
        }

        return $query->orderBy($col, $dir);
    }

    protected function paginationMeta($page): array
    {
        return ['pagination' => [
            'total' => $page->total(),
            'per_page' => $page->perPage(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
        ]];
    }
}
