<?php

namespace App\Http\Requests\Employee;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $employee = $this->route('employee');

        if (! $user || ! $employee) {
            return false;
        }

        // Admin can update any employee
        if ($user->isAdmin()) {
            return true;
        }

        // Manager can only update employees in their own store
        if ($user->isManager()) {
            return $employee->store_id === $user->employee?->store_id;
        }

        // Employees cannot update other employees via this endpoint
        return false;
    }

    public function rules(): array
    {
        $employeeId = $this->route('employee')?->id;
        $userId = $this->route('employee')?->user_id;

        return [
            'name' => ['sometimes', 'string', 'max:100'],
            'email' => ['sometimes', 'email', 'max:150', Rule::unique('users', 'email')->ignore($userId)],
            'store_id' => ['sometimes', Rule::exists('stores', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'pay_basis' => ['sometimes', 'nullable', Rule::in(['hourly', 'fixed'])],
            'position_id' => ['sometimes', Rule::exists('positions', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'employee_code' => ['sometimes', 'string', 'max:20', Rule::unique('employees', 'employee_code')->ignore($employeeId)],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'date_of_birth' => ['sometimes', 'nullable', 'date'],
            'hire_date' => ['sometimes', 'nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'Email đã tồn tại.',
            'employee_code.unique' => 'Mã nhân viên đã tồn tại.',
            'store_id.exists' => 'Cửa hàng không tồn tại.',
            'position_id.exists' => 'Chức vụ không tồn tại.',
        ];
    }

    protected function prepareForValidation(): void
    {
        // Manager cannot change store of employees
        if ($this->user() && $this->user()->isManager()) {
            $this->offsetUnset('store_id');
            $this->offsetUnset('role_id');
        }
    }
}
