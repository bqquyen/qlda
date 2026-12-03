<?php

namespace App\Http\Resources;

use App\Models\Employee;
use App\Models\LeaveRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkforceRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $leave = $this->resource instanceof LeaveRequest;

        return [
            'id' => $this->id, 'store_id' => $this->store_id, 'store_name' => $this->store?->name,
            'status' => $this->status, 'reason' => $this->reason,
            'decision_reason' => $this->admin_note, 'decided_at' => $this->decided_at?->toIso8601String(),
            'reviewer' => $this->approvedBy?->name, 'created_at' => $this->created_at->toIso8601String(),
            ...($leave ? [
                'employee' => $this->person($this->employee), 'leave_type' => $this->leave_type,
                'start_date' => $this->start_date->toDateString(), 'end_date' => $this->end_date->toDateString(),
                'total_days' => $this->total_days,
            ] : [
                'from_employee' => $this->person($this->fromEmployee), 'to_employee' => $this->person($this->toEmployee),
                'responded_at' => $this->responded_at?->toIso8601String(),
                'direction' => $request->user()->employee?->id === $this->to_employee_id ? 'incoming' : 'outgoing',
            ]),
        ];
    }

    private function person(?Employee $employee): ?array
    {
        return $employee ? ['id' => $employee->id, 'name' => $employee->user?->name, 'code' => $employee->employee_code] : null;
    }
}
