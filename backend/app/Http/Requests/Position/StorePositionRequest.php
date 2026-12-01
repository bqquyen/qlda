<?php

namespace App\Http\Requests\Position;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->isAdmin();
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', 'unique:positions,name'],
            'code' => ['required', 'string', 'max:20', 'unique:positions,code'],
            'base_salary' => ['required', 'numeric', 'min:0'],
            'hourly_rate' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên chức vụ.',
            'name.unique' => 'Tên chức vụ đã tồn tại.',
            'code.required' => 'Vui lòng nhập mã chức vụ.',
            'code.unique' => 'Mã chức vụ đã tồn tại.',
            'base_salary.required' => 'Vui lòng nhập mức lương cơ bản.',
            'base_salary.numeric' => 'Mức lương cơ bản phải là số.',
            'hourly_rate.required' => 'Vui lòng nhập mức lương theo giờ.',
            'hourly_rate.numeric' => 'Mức lương theo giờ phải là số.',
        ];
    }
}