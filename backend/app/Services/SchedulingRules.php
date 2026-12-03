<?php

namespace App\Services;

use App\Models\LeaveRequest;
use App\Models\Shift;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class SchedulingRules
{
    public function interval(Shift $shift, string $day): array
    {
        return $shift->intervalOn($day, config('attendance.timezone'));
    }

    public function overlaps(array $left, array $right): bool
    {
        return $left[0] < $right[1] && $right[0] < $left[1];
    }

    public function leaveInterval(string $start, string $end): array
    {
        $zone = config('attendance.timezone');

        return [CarbonImmutable::parse($start, $zone), CarbonImmutable::parse($end, $zone)->addDay()];
    }

    public function hasAttendance(WorkSchedule $schedule): bool
    {
        return $schedule->check_in_time !== null || $schedule->check_out_time !== null || $schedule->attendance !== null;
    }

    public function assertAssignment(int $employee, Shift $shift, string $day, Collection $existing, bool $cancelled = false, ?Collection $approvedLeave = null): void
    {
        $interval = $this->interval($shift, $day);
        foreach ($existing as $other) {
            $sameDay = $other->work_date->toDateString() === $day;
            if ($sameDay && $other->shift_id === $shift->id) {
                $this->invalid('Nhân viên đã được phân công ca làm vào ngày này');
            }
            if (! $cancelled && $other->status !== 'cancelled'
                && $this->overlaps($interval, $this->interval($other->shift, $other->work_date->toDateString()))) {
                $this->invalid('Ca làm trùng lặp với ca làm đã có: '.$other->shift->name);
            }
            if ($sameDay) {
                $this->invalid('Nhân viên đã được phân công ca làm vào ngày này');
            }
        }
        if (! $cancelled) {
            $this->assertNoApprovedLeave($employee, $shift, $day, $approvedLeave);
        }
    }

    public function assertNoApprovedLeave(int $employee, Shift $shift, string $day, ?Collection $approvedLeave = null): void
    {
        $interval = $this->interval($shift, $day);
        $leave = $approvedLeave ?? LeaveRequest::where('employee_id', $employee)->where('status', 'approved')
            ->whereDate('start_date', '<=', $interval[1]->toDateString())
            ->whereDate('end_date', '>=', $day)->lockForUpdate()->get();
        foreach ($leave as $request) {
            if ($this->overlaps($interval, $this->leaveInterval($request->start_date->toDateString(), $request->end_date->toDateString()))) {
                $this->invalid('Ca làm trùng với kỳ nghỉ đã duyệt.');
            }
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['work_date' => $message]);
    }
}
