<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Shift;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShiftUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $shift = $this->route('shift');

        return $user->can('update', $shift)
            && ($user->isAdmin() || ! $this->has('store_id') || (string) $shift->store_id === (string) $this->input('store_id'));
    }

    public function rules(): array
    {
        return [
            'store_id' => ['sometimes', 'required', Rule::exists('stores', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'position_id' => ['nullable', Rule::exists('positions', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:20',
                Rule::unique('shifts', 'code')->ignore($this->route('shift')),
            ],
            'start_time' => ['sometimes', 'required', 'date_format:H:i,H:i:s'],
            'end_time' => ['sometimes', 'required', 'date_format:H:i,H:i:s'],
            'break_minutes' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'store_id.required' => 'Vui lòng chọn cửa hàng.',
            'store_id.exists' => 'Cửa hàng không tồn tại.',
            'position_id.exists' => 'Chức vụ không tồn tại.',
            'name.required' => 'Vui lòng nhập tên ca làm.',
            'name.max' => 'Tên ca làm không vượt quá 100 ký tự.',
            'code.required' => 'Vui lòng nhập mã ca làm.',
            'code.max' => 'Mã ca làm không vượt quá 20 ký tự.',
            'code.unique' => 'Mã ca làm đã tồn tại tại cửa hàng này.',
            'start_time.required' => 'Vui lòng giờ bắt đầu.',
            'start_time.date_format' => 'Giờ bắt đầu phải định dạng HH:MM.',
            'end_time.required' => 'Vui lòng giờ kết thúc.',
            'end_time.date_format' => 'Giờ kết thúc phải định dạng HH:MM.',
            'break_minutes.integer' => 'Thời gian nghỉ phải là số nguyên.',
            'break_minutes.min' => 'Thời gian nghỉ không âm.',
        ];
    }

    public function attributes(): array
    {
        return [
            'store_id' => 'cửa hàng',
            'position_id' => 'chức vụ',
            'name' => 'tên ca làm',
            'code' => 'mã ca làm',
            'start_time' => 'giờ bắt đầu',
            'end_time' => 'giờ kết thúc',
            'break_minutes' => 'thời gian nghỉ (phút)',
        ];
    }
}