<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PayrollPeriod;
use App\Models\Position;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class PayrollInputs
{
    public function __construct(private AttendanceClock $clock, private CompensationHistory $history) {}

    public function collect(PayrollPeriod $period, Employee $employee, ?string $basis, bool $locked = false, int $version = 3): array
    {
        $start = $period->start_date->toDateString();
        $end = $period->end_date->toDateString();
        $timezone = config('attendance.timezone');
        $startUtc = CarbonImmutable::parse($start, $timezone)->utc();
        $endUtc = CarbonImmutable::parse($end, $timezone)->addDay()->utc();

        $employment = $version >= 3 ? $this->history->employment($employee, $startUtc, $endUtc) : null;
        $positionIds = array_filter([$employee->position_id, $employment['position']['value'] ?? null]);
        $positionQuery = Position::withTrashed()->whereKey(array_values(array_unique($positionIds)))->orderBy('id');
        $positions = ($locked ? $positionQuery->lockForUpdate() : $positionQuery)->get()->keyBy('id');
        $position = $positions->get($employee->position_id);
        $evidence = $employment
            ? $this->history->evidence($employment, $basis, $startUtc, $endUtc, $locked)
            : $this->history->legacyEvidence($employee, $basis, $startUtc, $endUtc);

        $overlappingAttendance = $this->clock->overlappingIntervals();
        $overlappingLeave = $this->clock->overlappingApprovedLeave();
        $eligible = $this->clock->applyPayrollEligibility(
            Attendance::where('attendances.employee_id', $employee->id)->select('attendances.id')
        );
        $candidates = Attendance::query()
            ->leftJoinSub($eligible, 'eligible_attendance', 'eligible_attendance.id', '=', 'attendances.id')
            ->leftJoin('work_schedules as source_schedule', 'source_schedule.id', '=', 'attendances.work_schedule_id')
            ->where(fn (Builder $query) => $query->where('attendances.employee_id', $employee->id)
                ->orWhere('source_schedule.employee_id', $employee->id))
            ->where(function (Builder $query) use ($start, $end, $startUtc, $endUtc) {
                $query->where(fn (Builder $linked) => $linked->whereDate('source_schedule.work_date', '>=', $start)
                    ->whereDate('source_schedule.work_date', '<=', $end))
                    ->orWhere(function (Builder $unlinked) use ($startUtc, $endUtc) {
                        $unlinked->whereNull('source_schedule.id')->where(function (Builder $actual) use ($startUtc, $endUtc) {
                            $actual->where(fn (Builder $in) => $in->where('attendances.check_in_at', '>=', $startUtc)
                                ->where('attendances.check_in_at', '<', $endUtc))
                                ->orWhere(fn (Builder $out) => $out->where('attendances.check_out_at', '>', $startUtc)
                                    ->where('attendances.check_out_at', '<', $endUtc))
                                ->orWhere(fn (Builder $spanning) => $spanning->where('attendances.check_in_at', '<', $startUtc)
                                    ->where('attendances.check_out_at', '>=', $endUtc));
                        });
                    });
            })
            ->select('attendances.*', 'source_schedule.work_date', 'source_schedule.store_id', 'source_schedule.status as schedule_status',
                'source_schedule.employee_id as scheduled_employee_id', 'source_schedule.shift_id as scheduled_shift_id',
                'eligible_attendance.id as eligible_attendance_id')
            ->selectRaw('EXISTS ('.$overlappingAttendance->toSql().') AS has_actual_overlap', $overlappingAttendance->getBindings())
            ->selectRaw('EXISTS ('.$overlappingLeave->toSql().') AS has_approved_leave_overlap', $overlappingLeave->getBindings())
            ->orderBy('attendances.id');
        $attendance = [];
        $issues = [];
        $seconds = 0;
        foreach ($candidates->cursor() as $row) {
            if ($row->check_in_at === null && $row->check_out_at === null && $row->schedule_status === 'cancelled') {
                continue;
            }
            $included = $row->eligible_attendance_id !== null;
            $duration = $included ? $row->check_out_at->timestamp - $row->check_in_at->timestamp : null;
            $attendance[] = [
                'id' => $row->id,
                'revision' => $row->revision,
                'schedule_id' => $row->work_schedule_id,
                'work_date' => $row->work_date === null ? null : substr($row->work_date, 0, 10),
                'store_id' => $row->store_id,
                'shift_id' => $row->shift_id,
                'scheduled_shift_id' => $row->scheduled_shift_id,
                'scheduled_employee_id' => $row->scheduled_employee_id,
                'schedule_status' => $included ? null : $row->schedule_status,
                'check_in_at' => $row->check_in_at?->toIso8601String(),
                'check_out_at' => $row->check_out_at?->toIso8601String(),
                'overtime_minutes' => $row->overtime_minutes,
                'seconds' => $duration,
            ];
            $seconds += $duration ?? 0;
            if (! $included) {
                $issues[] = [
                    'attendance_id' => $row->id,
                    'reason' => $this->clock->reconciliationReason($row) ?? match (true) {
                        $row->work_date === null => 'unlinked_attendance',
                        $row->check_out_at === null && $row->check_in_at !== null => 'missing_checkout',
                        default => 'ineligible_attendance',
                    },
                ];
            }
        }

        $schedules = [];
        $unfinishedUntil = null;
        $assigned = WorkSchedule::where('employee_id', $employee->id)->whereBetween('work_date', [$start, $end])
            ->with(['shift', 'attendance'])->orderBy('id')->get();
        foreach ($assigned as $schedule) {
            [$startsAt, $endsAt] = $this->clock->interval($schedule);
            $record = $this->clock->record($schedule);
            $schedules[] = [
                'id' => $schedule->id, 'version' => $schedule->attendance_version,
                'date' => $schedule->work_date->toDateString(), 'status' => $schedule->status,
                'shift_id' => $schedule->shift_id, 'store_id' => $schedule->store_id,
                'starts_at' => $startsAt->toIso8601String(), 'ends_at' => $endsAt->toIso8601String(),
            ];
            if ($schedule->status === 'cancelled') {
                continue;
            }
            $deadline = $record?->check_out_at ?? $this->clock->closesAt($endsAt)->addSecond();
            if ($unfinishedUntil === null || $deadline->gt($unfinishedUntil)) {
                $unfinishedUntil = $deadline;
            }
            if ($record === null && ($schedule->status !== 'scheduled' || $schedule->check_in_time !== null || $schedule->check_out_time !== null)) {
                $issues[] = ['reason' => 'schedule_attendance_missing', 'schedule_id' => $schedule->id];
            }
        }

        return [
            'version' => $version,
            'start_date' => $start,
            'end_date' => $end,
            'employee_id' => $employee->id,
            'employee_code' => $employee->employee_code,
            'employee_name' => $employee->user()->withTrashed()->value('name'),
            'store_id' => $employee->store_id,
            'store_name' => $employee->store()->withTrashed()->value('name'),
            'position_id' => $position?->id,
            'hire_date' => $employee->hire_date?->toDateString(),
            'employment_active' => $employee->is_active,
            'deleted_at' => $employee->deleted_at?->toIso8601String(),
            'basis' => $basis,
            'current_position_rate' => match ($basis) {
                'hourly' => $position?->hourly_rate,
                'fixed' => $position?->base_salary,
                default => null,
            },
            'attendance' => $attendance,
            'approved_leave' => LeaveRequest::where('employee_id', $employee->id)->where('status', 'approved')
                ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)
                ->orderBy('id')->get(['id', 'store_id', 'start_date', 'end_date', 'leave_type'])
                ->map(fn (LeaveRequest $leave) => [
                    'id' => $leave->id,
                    'store_id' => $leave->store_id,
                    'start_date' => $leave->start_date->toDateString(),
                    'end_date' => $leave->end_date->toDateString(),
                    'type' => $leave->leave_type,
                ])->all(),
            'issues' => $issues,
            'seconds' => $seconds,
            'schedules' => $schedules,
            'period_ends_at' => $endUtc->toIso8601String(),
            'unfinished_until' => $unfinishedUntil?->toIso8601String(),
            'compensation_history' => $evidence,
        ];
    }

    public function confirmationBlocker(array $inputs): ?string
    {
        $now = $this->clock->now();
        if ($now->lt(CarbonImmutable::parse($inputs['period_ends_at']))) {
            return 'payroll_period_open';
        }

        return $inputs['unfinished_until'] && $now->lt(CarbonImmutable::parse($inputs['unfinished_until']))
            ? 'unfinished_scheduled_work'
            : null;
    }

    public function hash(array $inputs): string
    {
        return hash('sha256', json_encode($inputs, JSON_THROW_ON_ERROR));
    }
}
