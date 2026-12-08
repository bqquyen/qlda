<?php

namespace App\Http\Requests\Position;

use App\Rules\WholeVnd;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->isAdmin();
    }

    public function rules(): array
    {
        $positionId = $this->route('position')?->id;

        return [
            'name' => ['sometimes', 'string', 'max:100', Rule::unique('positions', 'name')->ignore($positionId)],
            'code' => ['sometimes', 'string', 'max:20', Rule::unique('positions', 'code')->ignore($positionId)],
            'base_salary' => ['sometimes', new WholeVnd],
            'hourly_rate' => ['sometimes', new WholeVnd],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'Tên chức vụ đã tồn tại.',
            'code.unique' => 'Mã chức vụ đã tồn tại.',
        ];
    }
}
