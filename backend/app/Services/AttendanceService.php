<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Policies\AttendancePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    public function __construct(private AttendanceClock $clock, private AttendancePolicy $policy) {}

    public function canPunch(WorkSchedule $schedule, CarbonImmutable $now, bool $checkout): bool
    {
        $state = $this->clock->state($schedule, $now);
        [$start, $end] = $this->clock->interval($schedule);
        $record = $schedule->attendance;

        if (! $schedule->employee?->is_active || $schedule->employee->store_id !== $schedule->store_id
            || ! $schedule->store?->is_active || $schedule->store->trashed() || ! $schedule->shift->is_active || $schedule->shift->trashed()
            || $schedule->shift->store_id !== $schedule->store_id
            || ($record && ! $record->matchesSchedule($schedule))) {
            return false;
        }

        return $checkout
            ? $state === 'checked_in' && $schedule->status === 'in_progress' && $now->gte($record->check_in_at)
            : $state === 'not_checked_in' && $schedule->status === 'scheduled' && ! $record
                && $schedule->check_in_time === null && $schedule->check_out_time === null
                && $now->gte($this->clock->opensAt($start)) && $now->lt($end);
    }

    public function canCorrect(WorkSchedule $schedule, CarbonImmutable $now): bool
    {
        [$start] = $this->clock->interval($schedule);

        return in_array($schedule->status, ['scheduled', 'in_progress', 'completed', 'absent'], true)
            && $now->gte($start)
            && ($schedule->attendance
                ? $schedule->attendance->matchesSchedule($schedule)
                : $schedule->employee && ! $schedule->employee->trashed() && ! $schedule->shift->trashed()
                    && $schedule->store && ! $schedule->store->trashed());
    }

    public function punch(User $user, int $scheduleId, bool $checkout): WorkSchedule
    {
        return DB::transaction(function () use ($user, $scheduleId, $checkout) {
            [$schedule] = $this->lockContext($user, $scheduleId, false);
            $schedule->setRelation('shift', Shift::withTrashed()->lockForUpdate()->findOrFail($schedule->shift_id));
            $schedule->setRelation('store', Store::lockForUpdate()->find($schedule->store_id));
            $now = $this->clock->now();
            if (! $this->canPunch($schedule, $now, $checkout)) {
                $this->invalid($checkout ? 'Không thể chấm công ra cho ca này.' : 'Không thể chấm công vào cho ca này.');
            }

            $in = $checkout ? $schedule->attendance->check_in_at : $now;
            $out = $checkout ? $now : null;
            if (! $checkout) {
                $this->assertNoApprovedLeave($schedule, $in, $out);
            }
            $this->assertNoOverlap($schedule, $in, $out, $now);

            return $this->save($schedule, $in, $out);
        }, 3);
    }

    public function correct(User $user, int $scheduleId, array $data, ?string $ip): WorkSchedule
    {
        return DB::transaction(function () use ($user, $scheduleId, $data, $ip) {
            [$schedule, $actor] = $this->lockContext($user, $scheduleId, true);
            $schedule->setRelation('shift', Shift::withTrashed()->lockForUpdate()->findOrFail($schedule->shift_id));
            $schedule->setRelation('store', Store::withTrashed()->lockForUpdate()->find($schedule->store_id));
            $now = $this->clock->now();
            abort_unless(($schedule->attendance?->revision ?? 0) === (int) $data['revision']
                && hash_equals($this->clock->scheduleVersion($schedule), $data['schedule_version']), 409,
                'Dữ liệu chấm công đã thay đổi. Vui lòng tải lại.');

            if (! $this->canCorrect($schedule, $now)) {
                $this->invalid('Không thể điều chỉnh chấm công cho ca này.');
            }

            [$start, $end] = $this->clock->interval($schedule);
            $margin = max(0, config('attendance.correction_margin_minutes'));
            $in = CarbonImmutable::parse($data['check_in_at'])->utc();
            $out = $data['check_out_at'] === null ? null : CarbonImmutable::parse($data['check_out_at'])->utc();
            if ($in->lt($start->subMinutes($margin)) || $in->gt($end->addMinutes($margin)) || $in->gt($now)) {
                throw ValidationException::withMessages(['check_in_at' => 'Giờ vào phải nằm trong khoảng điều chỉnh của ca và không ở tương lai.']);
            }
            if ($out && ($out->lt($in) || $out->gt($now) || $out->gt($end->addMinutes($margin)))) {
                throw ValidationException::withMessages(['check_out_at' => 'Giờ ra phải từ giờ vào trở đi, nằm trong khoảng điều chỉnh và không ở tương lai.']);
            }

            $this->assertNoApprovedLeave($schedule, $in, $out);
            $this->assertNoOverlap($schedule, $in, $out, $now);
            $before = $this->auditValues($schedule);
            $this->save($schedule, $in, $out);
            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'attendance.corrected',
                'table_name' => 'attendances',
                'record_id' => $schedule->attendance->id,
                'old_values' => $before,
                'new_values' => [...$this->auditValues($schedule), 'reason' => $data['reason']],
                'ip_address' => $ip,
            ]);

            return $schedule;
        }, 3);
    }

    private function lockContext(User $requestUser, int $scheduleId, bool $correction): array
    {
        // Match scheduling's update order. The schedule is the stable lock even
        // before the first attendance row exists.
        $schedule = WorkSchedule::lockForUpdate()->findOrFail($scheduleId);
        $actorEmployeeId = $requestUser->employee?->id;
        $employees = Employee::withTrashed()->whereKey(array_values(array_filter([$schedule->employee_id, $actorEmployeeId])))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $actor = User::lockForUpdate()->find($requestUser->id);
        abort_unless($actor && (int) $actor->session_version === (int) $requestUser->session_version, 403);

        $actorEmployee = $employees->get($actorEmployeeId);
        if ($actorEmployeeId !== null) {
            abort_unless($actorEmployee && ! $actorEmployee->trashed() && $actorEmployee->user_id === $actor->id, 403);
        }
        $actor->setRelation('employee', $actorEmployee);
        abort_unless($correction ? $this->policy->correct($actor, $schedule) : $this->policy->punch($actor, $schedule), 403);
        $schedule->setRelation('employee', $employees->get($schedule->employee_id));
        $schedule->setRelation('attendance', $schedule->attendance()->lockForUpdate()->first());

        return [$schedule, $actor];
    }

    private function assertNoApprovedLeave(WorkSchedule $schedule, CarbonImmutable $in, ?CarbonImmutable $out): void
    {
        if ($this->clock->overlappingApprovedLeave($in, $out)
            ->where('leave_requests.employee_id', $schedule->employee_id)->lockForUpdate()->first()) {
            $this->invalid('Giờ chấm công trùng với thời gian nghỉ phép đã duyệt.');
        }
    }

    private function assertNoOverlap(WorkSchedule $schedule, CarbonImmutable $in, ?CarbonImmutable $out, CarbonImmutable $now): void
    {
        [, $end] = $this->clock->interval($schedule);
        $actionable = $out === null && $now->lte($this->clock->closesAt($end));
        // The employee lock serializes writes across schedules and stores. A
        // locking read sees rows committed by a request that held it before us.
        $others = Attendance::where('employee_id', $schedule->employee_id)
            ->whereNotNull('check_in_at')
            ->where(fn ($query) => $query->whereNull('work_schedule_id')->orWhere('work_schedule_id', '!=', $schedule->id))
            ->where(fn ($query) => $query->whereNull('check_out_at')->orWhere('check_out_at', '>', $in->toDateTimeString()))
            ->lockForUpdate()->get();
        $others->load('workSchedule.shift');

        foreach ($others as $other) {
            if ($this->clock->invalidChronology($other)) {
                continue;
            }
            $otherIn = $other->check_in_at;
            $otherOut = $other->check_out_at;
            if ($otherOut === null) {
                $otherEnd = $other->scheduled_end_at;
                if (! $otherEnd && $other->workSchedule && $other->matchesSchedule($other->workSchedule)) {
                    [, $otherEnd] = $other->workSchedule->shift->intervalOn(
                        $other->workSchedule->work_date->toDateString(), config('attendance.timezone'),
                    );
                    $otherEnd = $otherEnd->toImmutable()->utc();
                }
                if (! $otherEnd || $now->gt($this->clock->closesAt($otherEnd))) {
                    continue;
                }
                if ($actionable) {
                    $this->invalid('Nhân viên còn ca đang mở. Hãy chấm công ra trước khi mở ca khác.');
                }
                $otherOut = $now;
            }

            $effectiveOut = $out ?? ($actionable ? $now : $in);
            $overlap = $in->lt($effectiveOut)
                ? $otherIn->lt($otherOut) && $in->lt($otherOut) && $otherIn->lt($effectiveOut)
                : $out === null && $otherIn->lte($in) && $in->lt($otherOut);
            if ($overlap) {
                $this->invalid('Giờ chấm công trùng với giờ thực tế của ca khác.');
            }
        }
    }

    private function save(WorkSchedule $schedule, CarbonImmutable $in, ?CarbonImmutable $out): WorkSchedule
    {
        [$start, $end] = $this->clock->interval($schedule);
        $record = $schedule->attendance ?? new Attendance;
        $record->fill([
            'employee_id' => $schedule->employee_id,
            'shift_id' => $schedule->shift_id,
            'work_schedule_id' => $schedule->id,
            'scheduled_start_at' => $start,
            'scheduled_end_at' => $end,
            'scheduled_break_minutes' => $record->scheduled_break_minutes ?? ($schedule->shift->break_minutes ?? 0),
            'check_in_at' => $in,
            'check_out_at' => $out,
            'revision' => ($record->revision ?? 0) + 1,
        ]);
        $this->clock->calculate($record, $start, $end);
        $record->save();

        $timezone = config('attendance.timezone');
        $schedule->update([
            'check_in_time' => $in->setTimezone($timezone)->toTimeString(),
            'check_out_time' => $out?->setTimezone($timezone)->toTimeString(),
            'status' => $out ? 'completed' : 'in_progress',
        ]);

        return $schedule->setRelation('attendance', $record);
    }

    private function auditValues(WorkSchedule $schedule): array
    {
        return [
            'schedule_id' => $schedule->id,
            'store_id' => $schedule->store_id,
            'schedule_status' => $schedule->status,
            'check_in_time' => $schedule->check_in_time,
            'check_out_time' => $schedule->check_out_time,
            'record' => $schedule->attendance?->only([
                'check_in_at', 'check_out_at', 'status', 'late_minutes', 'early_leave_minutes',
                'actual_work_seconds', 'scheduled_start_at', 'scheduled_end_at', 'scheduled_break_minutes', 'revision',
            ]),
        ];
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['schedule' => $message]);
    }
}
