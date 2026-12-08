<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\ShiftExchangeRequest;
use App\Models\Store;
use App\Models\WorkSchedule;
use App\Policies\WorkforceRequestPolicy;
use App\Services\AttendanceClock;
use Illuminate\Http\Request;

class DashboardController extends BaseController
{
    public function show(Request $request)
    {
        $user = $request->user();
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];
        $schedules = WorkSchedule::where('work_schedules.work_date', $date)->where('work_schedules.status', '!=', 'cancelled');
        $stats = [];

        if ($user->isAdmin() || $user->isManager()) {
            $employees = Employee::query();
            $stores = Store::query();
            if ($user->isManager()) {
                $storeId = $user->employee?->store_id;
                $employees->where('store_id', $storeId);
                $stores->whereKey($storeId);
                $schedules->where('work_schedules.store_id', $storeId);
            }
            $stats = [
                'employees' => (clone $employees)->count(),
                'stores' => $stores->count(),
                'active' => (clone $employees)->where('is_active', true)->count(),
                'inactive' => $employees->where('is_active', false)->count(),
            ];
        } else {
            $schedules->where('work_schedules.employee_id', $user->employee?->id);
        }

        $completed = clone $schedules;
        $clock = app(AttendanceClock::class);
        $clock->applyStatus($completed, 'completed', $clock->now());

        $scope = app(WorkforceRequestPolicy::class);

        return $this->successResponse([
            ...$stats,
            'schedules' => $schedules->count(),
            'attendance_completed' => $completed->count(),
            'payroll_available' => $user->isAdmin() || $user->isEmployee(),
            'attendance_on_time' => $completed->where('attendances.late_minutes', 0)->count(),
            'leave_pending' => $scope->scope(LeaveRequest::query(), $user)->where('status', 'pending')->count(),
            'exchange_pending' => $scope->scope(ShiftExchangeRequest::query(), $user)->whereIn('status', ['pending', 'accepted'])->count(),
        ]);
    }
}
