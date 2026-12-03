<?php

namespace App\Http\Requests\Api\V1;

use App\Policies\AttendancePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AttendanceCorrectionRequest extends FormRequest
{
    public function authorize(AttendancePolicy $policy): bool
    {
        return $policy->correct($this->user(), $this->route('schedule'));
    }

    public function rules(): array
    {
        return [
            'check_in_at' => ['required', 'date_format:Y-m-d\TH:i:sP'],
            'check_out_at' => ['present', 'nullable', 'date_format:Y-m-d\TH:i:sP'],
            'schedule_version' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/'],
            'revision' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'check_in_at.required' => 'Vui lòng nhập giờ vào thực tế.',
            'check_in_at.date_format' => 'Giờ vào không đúng định dạng hoặc thiếu múi giờ.',
            'check_out_at.present' => 'Vui lòng gửi giờ ra hoặc để trống.',
            'check_out_at.date_format' => 'Giờ ra không đúng định dạng hoặc thiếu múi giờ.',
            'reason.required' => 'Vui lòng nhập lý do điều chỉnh.',
            'reason.string' => 'Lý do điều chỉnh phải là văn bản.',
            'reason.max' => 'Lý do điều chỉnh không được vượt quá 500 ký tự.',
            'schedule_version.*' => 'Phiên bản lịch không hợp lệ. Vui lòng tải lại dữ liệu.',
            'revision.required' => 'Thiếu phiên bản chấm công. Vui lòng tải lại dữ liệu.',
            'revision.*' => 'Phiên bản chấm công không hợp lệ.',
        ];
    }

    protected function failedAuthorization()
    {
        abort(403, 'Bạn không có quyền điều chỉnh ca chấm công này.');
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (array_diff(array_keys($this->all()), array_keys($this->rules())) as $field) {
                $validator->errors()->add($field, 'Yêu cầu chứa trường không được phép.');
            }
        }];
    }
}
