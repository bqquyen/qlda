<?php

namespace App\Http\Requests\Employee;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user && ($user->isAdmin() || $user->isManager());
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'store_id' => ['required', 'exists:stores,id'],
            'position_id' => ['required', 'exists:positions,id'],
            'employee_code' => ['required', 'string', 'max:20', 'unique:employees,employee_code'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'date_of_birth' => ['nullable', 'date'],
            'hire_date' => ['nullable', 'date'],
            'is_active' => ['boolean'],
            'role_id' => ['required', 'exists:roles,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập họ tên.',
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Email không đúng định dạng.',
            'email.unique' => 'Email đã tồn tại.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
            'password.min' => 'Mật khẩu phải có ít nhất 8 ký tự.',
            'store_id.required' => 'Vui lòng chọn cửa hàng.',
            'store_id.exists' => 'Cửa hàng không tồn tại.',
            'position_id.required' => 'Vui lòng chọn chức vụ.',
            'position_id.exists' => 'Chức vụ không tồn tại.',
            'employee_code.required' => 'Vui lòng nhập mã nhân viên.',
            'employee_code.unique' => 'Mã nhân viên đã tồn tại.',
            'role_id.required' => 'Vui lòng chọn vai trò.',
            'role_id.exists' => 'Vai trò không tồn tại.',
        ];
    }

    protected function prepareForValidation(): void
    {
        // Manager can only create employees in their own store
        if ($this->user() && $this->user()->isManager()) {
            $this->merge([
                'store_id' => $this->user()->employee->store_id,
            ]);
        }
    }
}