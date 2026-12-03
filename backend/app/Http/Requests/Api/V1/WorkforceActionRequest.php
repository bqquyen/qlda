<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class WorkforceActionRequest extends FormRequest
{
    public function rules(): array
    {
        if ($this->isMethod('POST')) {
            $fields = $this->routeIs('leave-requests.store')
                ? ['leave_type' => ['required', 'in:annual,sick,personal,unpaid,other'],
                    'start_date' => ['required', 'date_format:Y-m-d'],
                    'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date']]
                : ['work_schedule_id' => ['required', 'integer', 'min:1'],
                    'target_schedule_id' => ['required', 'integer', 'min:1', 'different:work_schedule_id']];

            return [...$fields, 'reason' => ['required', 'string', 'max:500']];
        }

        return [
            'action' => ['required', 'in:accept,decline,approve,reject,cancel'],
            'version' => ['required_if:action,accept,approve,reject', 'nullable', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'reason' => ['required_if:action,approve,reject,decline', 'nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (array_diff(array_keys($this->all()), array_keys($this->rules())) as $field) {
                $validator->errors()->add($field, 'Yêu cầu chứa trường không được phép.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'leave_type.*' => 'Chọn loại nghỉ hợp lệ.',
            'start_date.*' => 'Nhập ngày bắt đầu hợp lệ.',
            'end_date.*' => 'Ngày kết thúc phải từ ngày bắt đầu trở đi.',
            'work_schedule_id.*' => 'Chọn lịch của bạn.',
            'target_schedule_id.*' => 'Chọn một lịch khác để đổi ca.',
            'action.*' => 'Thao tác không hợp lệ.',
            'version.*' => 'Vui lòng tải lại yêu cầu.',
            'reason.*' => 'Nhập lý do, tối đa 500 ký tự.',
        ];
    }
}
