<?php

namespace App\Http\Controllers\Api\Hr;

use App\Http\Controllers\Api\Hr\Concerns\ImportsEmployees;
use App\Http\Controllers\Api\Hr\Concerns\ManagesEmployeeRecords;
use App\Http\Controllers\Controller;
use App\Http\Resources\EmployeeResource;
use App\Models\Hr\Employee;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Non-teaching staff. Same table as Teachers, separated by employee_type. */
class StaffController extends Controller
{
    use ImportsEmployees, ManagesEmployeeRecords;

    protected function employeeType(): string
    {
        return 'staff';
    }

    protected function label(): string
    {
        return 'Staff';
    }

    public function index(Request $request): JsonResponse
    {
        $query = $this->applyFilters(
            Employee::query()->with(['designation', 'hrSection'])->staff(),
            $request,
        );

        $page = $query->paginate(min((int) $request->query('per_page', 25), 200));

        return ApiResponse::success(
            EmployeeResource::collection($page),
            'Staff retrieved successfully.',
            $this->paginationMeta($page),
        );
    }

    public function store(Request $request): JsonResponse
    {
        $branchId = $this->branchId();
        $data = $request->validate($this->rules($branchId));

        $employee = $this->createEmployee($data, $branchId);

        return ApiResponse::success(
            new EmployeeResource($employee->fresh($this->detailRelations())),
            'Staff created successfully.',
            status: 201,
        );
    }

    public function show(int $id): JsonResponse
    {
        $employee = Employee::with($this->detailRelations())->staff()->findOrFail($id);

        return ApiResponse::success(new EmployeeResource($employee), 'Staff retrieved successfully.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $branchId = $this->branchId();
        $employee = Employee::staff()->findOrFail($id);
        $data = $request->validate($this->rules($branchId, $id));

        $this->updateEmployee($employee, $data, $branchId);

        return ApiResponse::success(
            new EmployeeResource($employee->fresh($this->detailRelations())),
            'Staff updated successfully.',
        );
    }

    public function destroy(int $id): JsonResponse
    {
        Employee::staff()->findOrFail($id)->delete();

        return ApiResponse::success(null, 'Staff deleted successfully.');
    }
}
