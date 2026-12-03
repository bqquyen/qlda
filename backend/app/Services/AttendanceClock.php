<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class AttendanceClock
{
    public const STATES = ['not_checked_in', 'checked_in', 'completed', 'missing_checkout', 'absent', 'requires_reconciliation'];

    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC')->startOfSecond();
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    public function interval(WorkSchedule $schedule): array
    {
        $record = $this->record($schedule);
        if ($record?->scheduled_start_at && $record->scheduled_end_at) {
            return [$record->scheduled_start_at, $record->scheduled_end_at];
        }

        [$start, $end] = $schedule->shift->intervalOn($schedule->work_date->toDateString(), config('attendance.timezone'));

        return [$start->toImmutable()->utc(), $end->toImmutable()->utc()];
    }

    public function record(WorkSchedule $schedule): ?Attendance
    {
        $record = $schedule->attendance;

        return $record?->matchesSchedule($schedule) ? $record : null;
    }

    public function opensAt(CarbonImmutable $start): CarbonImmutable
    {
        return $start->subMinutes(max(0, config('attendance.check_in_lead_minutes')));
    }

    public function closesAt(CarbonImmutable $end): CarbonImmutable
    {
        return $end->addMinutes(max(0, config('attendance.check_out_grace_minutes')));
    }

    public function scheduleVersion(WorkSchedule $schedule): string
    {
        [$start, $end] = $this->interval($schedule);
        $breakMinutes = $this->record($schedule)?->scheduled_break_minutes ?? $schedule->shift->break_minutes ?? 0;

        return hash('sha256', implode('|', [
            $schedule->id, $schedule->attendance_version ?? 0, $schedule->employee_id, $schedule->store_id,
            $schedule->shift_id, $schedule->work_date->toDateString(), $schedule->status,
            $start->timestamp, $end->timestamp, $breakMinutes,
        ]));
    }

    public function invalidChronology(?Attendance $record): bool
    {
        return $record?->check_out_at !== null
            && ($record->check_in_at === null || $record->check_out_at->lt($record->check_in_at));
    }

    public function state(WorkSchedule $schedule, CarbonImmutable $now): string
    {
        $record = $this->record($schedule);
        [, $end] = $this->interval($schedule);

        return match (true) {
            $schedule->status === 'cancelled' => 'cancelled',
            $this->invalidChronology($record) => 'requires_reconciliation',
            $record?->check_out_at !== null => 'completed',
            $record?->check_in_at !== null => $now->gt($this->closesAt($end)) ? 'missing_checkout' : 'checked_in',
            default => $now->gte($end) ? 'absent' : 'not_checked_in',
        };
    }

    public function applyStatus(Builder $query, string $status, CarbonImmutable $now): void
    {
        $query->leftJoin('attendances', fn ($join) => $join
            ->on('attendances.work_schedule_id', '=', 'work_schedules.id')
            ->on('attendances.employee_id', '=', 'work_schedules.employee_id')
            ->where(fn ($links) => $links->whereNull('attendances.shift_id')
                ->orWhereColumn('attendances.shift_id', 'work_schedules.shift_id')))
            ->join('shifts', 'shifts.id', '=', 'work_schedules.shift_id');

        // Historical snapshots are UTC. For unrecorded schedules compare a local
        // end time against a local cutoff, including the overnight date rollover.
        $localEnd = $query->getConnection()->getDriverName() === 'sqlite'
            ? "datetime(work_schedules.work_date || ' ' || shifts.end_time, CASE WHEN shifts.end_time < shifts.start_time THEN '+1 day' ELSE '+0 days' END)"
            : 'TIMESTAMP(DATE_ADD(work_schedules.work_date, INTERVAL (shifts.end_time < shifts.start_time) DAY), shifts.end_time)';
        $localNow = $now->setTimezone(config('attendance.timezone'))->toDateTimeString();
        $endBefore = function (Builder $builder, CarbonImmutable $cutoff, string $local, string $operator) use ($localEnd) {
            $builder->where('attendances.scheduled_end_at', $operator, $cutoff->toDateTimeString())
                ->orWhere(fn (Builder $legacy) => $legacy->whereNull('attendances.scheduled_end_at')
                    ->whereRaw("$localEnd $operator ?", [$local]));
        };

        if ($status === 'completed') {
            $query->whereNotNull('attendances.check_in_at')
                ->whereColumn('attendances.check_out_at', '>=', 'attendances.check_in_at');

            return;
        }

        if ($status === 'requires_reconciliation') {
            $query->whereNotNull('attendances.check_out_at')->where(fn (Builder $builder) => $builder
                ->whereNull('attendances.check_in_at')
                ->orWhereColumn('attendances.check_out_at', '<', 'attendances.check_in_at'));

            return;
        }

        if (in_array($status, ['checked_in', 'missing_checkout'], true)) {
            $cutoff = $now->subMinutes(max(0, config('attendance.check_out_grace_minutes')));
            $operator = $status === 'checked_in' ? '>=' : '<';
            $query->whereNotNull('attendances.check_in_at')->whereNull('attendances.check_out_at')
                ->where(fn (Builder $builder) => $endBefore($builder, $cutoff, $cutoff->setTimezone(config('attendance.timezone'))->toDateTimeString(), $operator));

            return;
        }

        $query->whereNull('attendances.check_in_at')->whereNull('attendances.check_out_at')->where(fn (Builder $builder) => $endBefore(
            $builder, $now, $localNow, $status === 'absent' ? '<=' : '>',
        ));
    }

    public function calculate(Attendance $record, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $in = $record->check_in_at;
        $out = $record->check_out_at;
        $record->late_minutes = $this->minutesOutside($in->timestamp - $start->timestamp, 'late_grace_minutes');
        $record->early_leave_minutes = $out
            ? $this->minutesOutside($end->timestamp - $out->timestamp, 'early_grace_minutes') : 0;
        $record->actual_work_seconds = $out ? $out->timestamp - $in->timestamp : null;
        $record->status = $out ? 'completed' : 'checked_in';
    }

    private function minutesOutside(int $seconds, string $grace): int
    {
        return $seconds > max(0, config("attendance.$grace")) * 60 ? (int) ceil($seconds / 60) : 0;
    }
}
