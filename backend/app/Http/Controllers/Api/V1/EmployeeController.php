<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Employee\StoreEmployeeRequest;
use App\Http\Requests\Employee\UpdateEmployeeRequest;
use App\Http\Resources\EmployeeResource;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Services\CompensationHistory;
use App\Support\AssignmentReferences;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeController extends BaseController
{
    private const RELATIONS = ['user.role', 'store', 'position'];

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Employee::class);
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'base_salary' => ['prohibited'],
            'hourly_rate' => ['prohibited'],
            'store_id' => ['sometimes', 'integer'],
            'position_id' => ['sometimes', 'integer'],
            'sort' => ['sometimes', Rule::in(['name', 'employee_code', 'hire_date', 'created_at', 'id'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Employee::with(self::RELATIONS);
        if ($request->user()->isManager()) {
            $query->where('store_id', $request->user()->employee?->store_id);
        }
        foreach (['store_id', 'position_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }
        if ($request->filled('search')) {
            $term = '%'.$filters['search'].'%';
            $query->where(fn ($employees) => $employees->where('employee_code', 'like', $term)
                ->orWhere('phone', 'like', $term)
                ->orWhereHas('user', fn ($users) => $users->where('name', 'like', $term)->orWhere('email', 'like', $term)));
        }

        $sort = $filters['sort'] ?? 'name';
        $query->orderBy($sort === 'name' ? User::select('name')->whereColumn('users.id', 'employees.user_id') : $sort,
            $filters['direction'] ?? 'asc');

        return $this->paginatedResponse($query->orderBy('id')->paginate($filters['per_page'] ?? 15)->withQueryString(),
            fn (Employee $employee) => new EmployeeResource($employee));
    }

    public function roles(Request $request)
    {
        Gate::authorize('create', Employee::class);
        $roles = Role::query()->select(['id', 'name', 'slug']);
        if ($request->user()->isManager()) {
            $roles->where('slug', 'employee');
        }

        return $this->successResponse($roles->orderBy('name')->get());
    }

    public function store(StoreEmployeeRequest $request, CompensationHistory $history)
    {
        Gate::authorize('create', Employee::class);
        abort_if($request->has('pay_basis') && ! $request->user()->isAdmin(), 403);
        $data = $request->validated();
        if ($request->user()->isManager()) {
            abort_unless((int) $data['store_id'] === $request->user()->employee?->store_id
                && Role::findOrFail($data['role_id'])->slug === 'employee', 403);
        }

        $employee = DB::transaction(function () use ($data, $request, $history) {
            AssignmentReferences::lockStore($data['store_id']);
            AssignmentReferences::lockPosition($data['position_id']);
            $user = User::create(Arr::only($data, ['name', 'email', 'password', 'role_id']));

            $employee = $user->employee()->create(Arr::except($data, ['name', 'email', 'password', 'role_id']));
            $history->employee($employee->refresh(), $request);

            return $employee;
        });

        return $this->successResponse(new EmployeeResource($employee->load(self::RELATIONS)), 201);
    }

    public function show(Employee $employee)
    {
        Gate::authorize('view', $employee);

        return $this->successResponse(new EmployeeResource($employee->load(self::RELATIONS)));
    }

    public function update(UpdateEmployeeRequest $request, Employee $employee, CompensationHistory $history)
    {
        abort_if($request->has('pay_basis') && ! $request->user()->isAdmin(), 403);
        DB::transaction(function () use ($request, $employee, $history) {
            $employee = Employee::lockForUpdate()->findOrFail($employee->id);
            Gate::authorize('update', $employee);
            $data = $request->validated();
            if ($request->user()->isManager()) {
                abort_unless($employee->user?->isEmployee(), 403);
                unset($data['store_id']);
            }
            $before = $history->employeeState($employee);
            $employee->fill(Arr::except($data, ['name', 'email']));
            if ($employee->isDirty('store_id') && $employee->workSchedules()->where('status', 'scheduled')->exists()) {
                throw ValidationException::withMessages(['store_id' => 'Hãy hủy lịch làm việc trước khi chuyển cửa hàng.']);
            }
            if ($employee->isDirty('store_id')) {
                if ($employee->workSchedules()->withUnresolvedPunch()->exists()) {
                    throw ValidationException::withMessages(['store_id' => 'Hãy đối soát ca chưa chấm công ra trước khi chuyển cửa hàng.']);
                }
                AssignmentReferences::lockStore($employee->store_id);
            }
            if ($employee->isDirty('position_id')) {
                AssignmentReferences::lockPosition($employee->position_id);
            }
            $user = User::lockForUpdate()->find($employee->user_id);
            $user?->update(Arr::only($data, ['name', 'email']));
            if ($employee->isDirty('is_active') && ! $employee->is_active) {
                $user?->revokeBrowserSessions();
            }
            $employee->save();
            if ($employee->wasChanged(['position_id', 'pay_basis', 'hire_date', 'is_active']) || $request->has('pay_basis')) {
                $history->employee($employee, $request, $before);
            }
        }, 3);

        return $this->show($employee->refresh());
    }

    public function destroy(Employee $employee, CompensationHistory $history)
    {
        DB::transaction(function () use ($employee, $history) {
            $employee = Employee::lockForUpdate()->findOrFail($employee->id);
            Gate::authorize('delete', $employee);
            if ($employee->workSchedules()->where('status', 'scheduled')->exists()) {
                throw ValidationException::withMessages(['employee' => 'Hãy hủy lịch làm việc trước khi xóa nhân viên.']);
            }
            abort_if($employee->user_id === request()->user()->id, 422);
            $before = $history->employeeState($employee);
            $employee->delete();
            $history->employee($employee, request(), $before);
            $user = User::lockForUpdate()->find($employee->user_id);
            $user?->revokeBrowserSessions();
            $user?->delete();
        }, 3);

        return $this->successResponse(null);
    }
}
