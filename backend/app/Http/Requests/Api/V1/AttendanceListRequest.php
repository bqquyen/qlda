<?php

namespace App\Http\Requests\Api\V1;

use App\Services\AttendanceClock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AttendanceListRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'start_date' => ['nullable', 'required_with:end_date', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'required_with:start_date', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'store_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(AttendanceClock::STATES)],
            'sort' => ['nullable', Rule::in(['work_date', 'employee_code'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'start_date.*' => 'Vui lòng nhập ngày bắt đầu hợp lệ.',
            'end_date.after_or_equal' => 'Ngày kết thúc phải từ ngày bắt đầu trở đi.',
            'end_date.*' => 'Vui lòng nhập ngày kết thúc hợp lệ.',
            'store_id.*' => 'Cửa hàng không hợp lệ.',
            'search.*' => 'Từ khóa tìm kiếm tối đa 100 ký tự.',
            'status.*' => 'Trạng thái chấm công không hợp lệ.',
            'sort.*' => 'Cách sắp xếp không hợp lệ.',
            'direction.*' => 'Chiều sắp xếp không hợp lệ.',
            'page.*' => 'Số trang không hợp lệ.',
            'per_page.*' => 'Số dòng mỗi trang phải từ 1 đến 100.',
        ];
    }
}
