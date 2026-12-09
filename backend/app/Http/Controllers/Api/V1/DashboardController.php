<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\Shift;
use App\Models\ShiftExchangeRequest;
use App\Models\Store;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Policies\PayrollPolicy;
use App\Policies\WorkforceRequestPolicy;
use App\Services\AttendanceClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class DashboardController extends BaseController
{
    public function show(Request $request, AttendanceClock $clock, WorkforceRequestPolicy $scope, PayrollPolicy $payrollPolicy)
    {
        $user = $request->user();
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];
        $today = CarbonImmutable::parse($date, config('attendance.timezone'));
        $now = $clock->now();
        $schedules = WorkSchedule::where('work_schedules.status', '!=', 'cancelled');
        $stats = [];
        $management = $user->isAdmin() || $user->isManager();

        if ($management) {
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

        $todaySchedules = (clone $schedules)->where('work_schedules.work_date', $date);
        $completed = clone $todaySchedules;
        $clock->applyStatus($completed, 'completed', $now);

        $lastWeek = $this->dateRange($schedules, $today->subDays(6), $today);
        $attendance = clone $lastWeek;
        $clock->applyStatus($attendance, 'completed', $now);
        $days = $attendance->selectRaw('work_schedules.work_date, count(*) as completed,
            sum(case when attendances.late_minutes = 0 then 1 else 0 end) as on_time')
            ->groupBy('work_schedules.work_date')->get()->keyBy(fn ($row) => $row->work_date->toDateString());

        $trend = [];
        for ($offset = 6; $offset >= 0; $offset--) {
            $day = $today->subDays($offset)->toDateString();
            $trend[] = ['date' => $day, 'completed' => (int) ($days[$day]->completed ?? 0), 'on_time' => (int) ($days[$day]->on_time ?? 0)];
        }

        $reconciliation = clone $lastWeek;
        $missingCheckout = clone $lastWeek;
        $clock->applyStatus($reconciliation, 'requires_reconciliation', $now);
        $clock->applyStatus($missingCheckout, 'missing_checkout', $now);

        $upcoming = $this->upcomingShifts($schedules, $today, $now, $clock, $management);

        $leave = $scope->scope(LeaveRequest::query(), $user);
        $exchange = $scope->scope(ShiftExchangeRequest::query(), $user);
        $recent = collect();
        foreach (['leave' => $leave, 'exchange' => $exchange] as $kind => $requestQuery) {
            $recent = $recent->concat((clone $requestQuery)->latest('updated_at')->orderByDesc('id')->limit(4)
                ->get(['id', 'status', 'updated_at'])->map(fn ($record) => [
                    'id' => $record->id, 'kind' => $kind, 'status' => $record->status, 'updated_at' => $record->updated_at->toIso8601String(),
                ]));
        }

        return $this->successResponse([
            ...$stats,
            'role' => $user->role->slug,
            'name' => $user->name,
            'store_name' => $user->isAdmin() ? null : $user->employee?->store?->name,
            'schedules' => $todaySchedules->count(),
            'attendance_completed' => $completed->count(),
            'payroll_available' => $user->isAdmin() || $user->isEmployee(),
            'attendance_on_time' => $completed->where('attendances.late_minutes', 0)->count(),
            'attendance_reconciliation' => $reconciliation->count(),
            'attendance_missing_checkout' => $missingCheckout->count(),
            'attendance_trend' => $trend,
            'upcoming' => $upcoming,
            'leave_pending' => (clone $leave)->where('status', 'pending')->count(),
            'exchange_pending' => (clone $exchange)->whereIn('status', ['pending', 'accepted'])->count(),
            'recent_requests' => $recent->sortByDesc('updated_at')->take(4)->values(),
            ...($user->isAdmin() ? ['payroll_period' => $this->latestPeriod()] : []),
            ...($user->isEmployee() ? ['latest_payslip' => $this->latestPayslip($user, $payrollPolicy)] : []),
        ]);
    }

    private function upcomingShifts(
        Builder $schedules,
        CarbonImmutable $today,
        CarbonImmutable $now,
        AttendanceClock $clock,
        bool $management,
    ): array {
        $timezone = config('attendance.timezone');
        $candidates = $this->dateRange($schedules, $today->subDay(), $today->addDays(6))
            ->with(['shift:id,name,start_time,end_time', 'attendance', 'store:id,name', 'employee:id,user_id', 'employee.user:id,name'])
            ->orderBy('work_schedules.work_date')
            ->orderBy(Shift::withTrashed()->select('start_time')->whereColumn('shifts.id', 'work_schedules.shift_id'))
            ->orderBy('work_schedules.id');

        $upcoming = [];
        foreach ($candidates->lazy(100) as $schedule) {
            [$start, $end] = $clock->interval($schedule);
            if ($end->lte($now)) {
                continue;
            }

            $start = $start->setTimezone($timezone);
            $end = $end->setTimezone($timezone);
            $upcoming[] = [
                'id' => $schedule->id,
                'date' => $schedule->work_date->toDateString(),
                'shift' => $schedule->shift->name,
                'starts_at' => $start->format('H:i'),
                'ends_at' => $end->format('H:i'),
                'overnight' => ! $start->isSameDay($end),
                'store' => $schedule->store?->name,
                'employee' => $management ? $schedule->employee?->user?->name : null,
            ];
            if (count($upcoming) === 6) {
                break;
            }
        }

        return $upcoming;
    }

    private function dateRange(Builder $query, CarbonImmutable $from, CarbonImmutable $through): Builder
    {
        return (clone $query)->whereBetween('work_schedules.work_date', [$from->toDateString(), $through->toDateString()]);
    }

    private function latestPeriod(): ?array
    {
        $period = PayrollPeriod::orderByDesc('start_date')->orderByDesc('id')->first(['id', 'name', 'status']);
        if ($period === null) {
            return null;
        }
        $counts = $period->payrolls()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'name' => $period->name,
            'status' => $period->status,
            'draft' => (int) ($counts['draft'] ?? 0),
            'confirmed' => (int) ($counts['confirmed'] ?? 0),
            'paid' => (int) ($counts['paid'] ?? 0),
        ];
    }

    private function latestPayslip(User $user, PayrollPolicy $policy): ?array
    {
        $slip = $policy->scope(Payroll::query(), $user)->with('payrollPeriod:id,name')
            ->orderByDesc(PayrollPeriod::select('start_date')->whereColumn('payroll_periods.id', 'payrolls.payroll_period_id'))
            ->orderByDesc('id')->first(['id', 'status', 'payroll_period_id']);

        return $slip ? ['name' => $slip->payrollPeriod->name, 'status' => $slip->status] : null;
    }
}
