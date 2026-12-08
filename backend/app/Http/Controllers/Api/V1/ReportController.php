<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Payroll;
use App\Models\WorkSchedule;
use App\Policies\PayrollPolicy;
use App\Policies\WorkforceRequestPolicy;
use App\Services\AttendanceClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class ReportController extends BaseController
{
    public function stats(Request $request, AttendanceClock $clock, PayrollPolicy $payrollPolicy, WorkforceRequestPolicy $workforcePolicy)
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $user->isManager(), 403);
        $range = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'store_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        $start = CarbonImmutable::parse($range['start_date']);
        $end = CarbonImmutable::parse($range['end_date']);
        abort_if($start->diffInDays($end) >= 366, 422, 'Chọn khoảng thời gian tối đa 366 ngày.');

        $schedules = WorkSchedule::where('work_schedules.work_date', '>=', $range['start_date'])
            ->where('work_schedules.work_date', '<', $end->addDay()->toDateString())
            ->where('work_schedules.status', '!=', 'cancelled');
        $employees = Employee::query();
        $storeId = $user->isManager() ? $user->employee->store_id : ($range['store_id'] ?? null);
        if ($storeId !== null) {
            $schedules->where('work_schedules.store_id', $storeId);
            $employees->where('store_id', $storeId);
        }

        $scheduledByDate = (clone $schedules)->selectRaw('work_date, COUNT(*) AS scheduled')
            ->groupBy('work_date')->get()->keyBy(fn (WorkSchedule $row) => $row->work_date->toDateString());
        $clock->applyStatus($schedules, 'completed', $clock->now());
        $attendanceByDate = $schedules->selectRaw(
            'work_schedules.work_date, COUNT(*) AS completed, SUM(CASE WHEN attendances.late_minutes = 0 THEN 1 ELSE 0 END) AS on_time'
        )->groupBy('work_schedules.work_date')->get()->keyBy(fn (WorkSchedule $row) => $row->work_date->toDateString());

        $series = [];
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $date = $day->toDateString();
            $series[] = [
                'date' => $date,
                'scheduled' => (int) ($scheduledByDate[$date]->scheduled ?? 0),
                'completed' => (int) ($attendanceByDate[$date]->completed ?? 0),
                'on_time' => (int) ($attendanceByDate[$date]->on_time ?? 0),
            ];
        }

        $leaves = $workforcePolicy->scope(LeaveRequest::query(), $user)
            ->when($storeId !== null, fn ($query) => $query->where('store_id', $storeId))
            ->whereDate('start_date', '<=', $range['end_date'])->whereDate('end_date', '>=', $range['start_date'])
            ->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $payroll = $user->isAdmin() ? $payrollPolicy->scope(Payroll::query(), $user)
            ->when($storeId !== null, fn ($query) => $query->where('payrolls.store_id', $storeId))
            ->whereHas('payrollPeriod', fn ($query) => $query
                ->whereDate('start_date', '<=', $range['end_date'])->whereDate('end_date', '>=', $range['start_date']))
            ->whereIn('status', ['confirmed', 'paid'])->selectRaw('status, SUM(total_salary) AS total')
            ->groupBy('status')->pluck('total', 'status') : null;

        return $this->successResponse([
            'employees' => $employees->count(),
            'active_employees' => $employees->where('is_active', true)->count(),
            'leaves' => (object) $leaves->all(),
            'payroll' => $payroll === null ? null : ['confirmed' => (string) ($payroll['confirmed'] ?? 0), 'paid' => (string) ($payroll['paid'] ?? 0)],
            'series' => $series,
        ]);
    }
}
