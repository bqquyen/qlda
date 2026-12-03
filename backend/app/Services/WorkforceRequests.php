<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Shift;
use App\Models\ShiftExchangeRequest;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Policies\WorkforceRequestPolicy;
use App\Support\AssignmentReferences;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkforceRequests
{
    public function __construct(private SchedulingRules $rules, private WorkforceRequestPolicy $policy, private AttendanceClock $clock) {}

    public function leave(User $user, array $data): LeaveRequest
    {
        return DB::transaction(function () use ($user, $data) {
            [$actor] = $this->people($user, []);
            abort_unless($actor->isEmployee(), 403);
            $employee = $actor->employee;
            [$start, $end] = $this->rules->leaveInterval($data['start_date'], $data['end_date']);
            if ($start->lt(CarbonImmutable::today(config('attendance.timezone')))) {
                $this->invalid('Ngày bắt đầu nghỉ không được trước hôm nay.');
            }
            $overlap = LeaveRequest::where('employee_id', $employee->id)->whereIn('status', ['pending', 'approved'])
                ->whereDate('start_date', '<=', $data['end_date'])->whereDate('end_date', '>=', $data['start_date'])
                ->lockForUpdate()->first();
            if ($overlap) {
                $this->invalid('Đã có yêu cầu nghỉ phép trùng ngày.');
            }

            return LeaveRequest::create([...$data, 'employee_id' => $employee->id, 'store_id' => $employee->store_id,
                'total_days' => (int) $start->diffInDays($end), 'status' => 'pending']);
        }, 5);
    }

    public function exchange(User $user, array $data): ShiftExchangeRequest
    {
        abort_unless($user->isEmployee(), 403);
        $employee = $user->employee;
        $visible = WorkSchedule::where('store_id', $employee->store_id)->whereKey([$data['work_schedule_id'], $data['target_schedule_id']]);
        abort_unless((clone $visible)->whereKey($data['work_schedule_id'])->where('employee_id', $employee->id)->exists()
            && (clone $visible)->whereKey($data['target_schedule_id'])->exists(), 403, 'Không có quyền yêu cầu đổi hai lịch này.');

        return DB::transaction(function () use ($user, $data) {
            $pair = $this->lockSchedules([$data['work_schedule_id'], $data['target_schedule_id']]);
            [$first, $second] = $pair;
            [$actor, $employees] = $this->people($user, [$first->employee_id, $second->employee_id]);
            abort_unless($actor->isEmployee() && $first->employee_id === $actor->employee->id
                && $first->store_id === $actor->employee->store_id && $second->store_id === $actor->employee->store_id, 403);
            $this->preparePair($pair, $employees);
            $this->assertAvailablePair($pair);
            $record = ShiftExchangeRequest::create([
                ...$data, 'from_employee_id' => $first->employee_id, 'to_employee_id' => $second->employee_id,
                'store_id' => $first->store_id, 'status' => 'pending', 'consent_version' => $this->pairVersion($pair),
                'schedule_history' => ['before' => $pair->map($this->snapshot(...))->all()],
            ]);

            return $record;
        }, 5);
    }

    public function decide(User $user, LeaveRequest|ShiftExchangeRequest $record, array $data, ?string $ip): LeaveRequest|ShiftExchangeRequest
    {
        if ($data['action'] === 'cancel') {
            return DB::transaction(function () use ($user, $record, $data, $ip) {
                $owner = $record instanceof LeaveRequest ? $record->employee_id : $record->from_employee_id;
                [$actor] = $this->people($user, [$owner]);
                $locked = $record->newQuery()->lockForUpdate()->findOrFail($record->id);
                abort_unless($actor->isEmployee() && $actor->employee->id === $owner, 403);
                $this->assertPending($locked, ['pending', ...($locked instanceof ShiftExchangeRequest ? ['accepted'] : [])]);

                return $this->recordDecision($locked, $actor, 'cancelled', $data['reason'] ?? null, $ip);
            }, 5);
        }

        return $record instanceof LeaveRequest
            ? $this->decideLeave($user, $record, $data, $ip)
            : $this->decideExchange($user, $record, $data, $ip);
    }

    private function decideLeave(User $user, LeaveRequest $record, array $data, ?string $ip): LeaveRequest
    {
        abort_unless(in_array($data['action'], ['approve', 'reject'], true), 422);

        return DB::transaction(function () use ($user, $record, $data, $ip) {
            // Discover first, lock affected schedules, then serialize on the employee
            // and re-read the range to catch assignments committed during discovery.
            $this->leaveSchedules($record, true);
            [$actor, $people] = $this->people($user, [$record->employee_id]);
            $locked = LeaveRequest::lockForUpdate()->findOrFail($record->id);
            $schedules = $this->leaveSchedules($locked, true);
            $this->lockReferences($schedules);
            abort_unless($this->policy->review($actor, $locked, $schedules)
                && (! $actor->isManager() || $people->get($locked->employee_id)?->store_id === $actor->employee->store_id), 403);
            $this->assertPending($locked, ['pending']);
            $this->assertVersion($data, $this->leaveVersion($locked, $schedules));
            if ($data['action'] === 'reject') {
                $locked->schedule_history = ['before' => $schedules->map($this->snapshot(...))->all()];

                return $this->recordDecision($locked, $actor, 'rejected', $data['reason'], $ip);
            }
            if (! $people->get($locked->employee_id)?->is_active) {
                $this->invalid('Nhân viên không còn hoạt động.');
            }

            if (LeaveRequest::where('employee_id', $locked->employee_id)->whereKeyNot($locked->id)->where('status', 'approved')
                ->whereDate('start_date', '<=', $locked->end_date->toDateString())
                ->whereDate('end_date', '>=', $locked->start_date->toDateString())->lockForUpdate()->first()) {
                $this->invalid('Đã có kỳ nghỉ được duyệt trùng ngày.');
            }
            $this->assertNoLeaveAttendance($locked);
            foreach ($schedules as $schedule) {
                if ($schedule->status !== 'scheduled' || $this->rules->hasAttendance($schedule)) {
                    $this->invalid('Có ca đã chấm công hoặc cần đối soát trong kỳ nghỉ.');
                }
            }
            $locked->schedule_history = ['before' => $schedules->map($this->snapshot(...))->all()];
            foreach ($schedules as $schedule) {
                $schedule->forceFill(['status' => 'cancelled', 'cancelled_by_leave_request_id' => $locked->id])->save();
            }
            $locked->schedule_history = [...$locked->schedule_history, 'after' => $schedules->map($this->snapshot(...))->all()];

            return $this->recordDecision($locked, $actor, 'approved', $data['reason'], $ip);
        }, 5);
    }

    private function decideExchange(User $user, ShiftExchangeRequest $record, array $data, ?string $ip): ShiftExchangeRequest
    {
        return DB::transaction(function () use ($user, $record, $data, $ip) {
            if (! $record->target_schedule_id) {
                $this->invalid('Yêu cầu cũ không có đủ hai lịch để xử lý.');
            }
            $pair = $this->lockSchedules([$record->work_schedule_id, $record->target_schedule_id]);
            [$first, $second] = $pair;
            [$actor, $employees] = $this->people($user, [$record->from_employee_id, $record->to_employee_id]);
            $locked = ShiftExchangeRequest::lockForUpdate()->findOrFail($record->id);
            $action = $data['action'];

            if (in_array($action, ['accept', 'decline'], true)) {
                abort_unless($actor->isEmployee() && $actor->employee->id === $locked->to_employee_id, 403);
                $this->assertPending($locked, ['pending']);
                if ($action === 'decline') {
                    $locked->responded_at = $this->clock->now();

                    return $this->recordDecision($locked, $actor, 'declined', $data['reason'], $ip);
                }
            } else {
                abort_unless(in_array($action, ['approve', 'reject'], true), 422);
                abort_unless($this->policy->review($actor, $locked, $pair), 403);
                $this->assertPending($locked, ['accepted']);
                if ($action === 'reject') {
                    $this->assertVersion($data, $this->exchangeVersion($locked, $pair));

                    return $this->recordDecision($locked, $actor, 'rejected', $data['reason'], $ip);
                }
            }
            $this->lockReferences($pair);
            $this->assertVersion($data, $this->exchangeVersion($locked, $pair));
            abort_unless($locked->consent_version === $this->pairVersion($pair)
                && $first->employee_id === $locked->from_employee_id && $second->employee_id === $locked->to_employee_id,
                409, 'Lịch đã thay đổi. Vui lòng tạo yêu cầu mới.');

            $this->preparePair($pair, $employees);
            if ($action === 'accept') {
                $locked->responded_at = $this->clock->now();

                return $this->recordDecision($locked, $actor, 'accepted', $data['reason'] ?? null, $ip);
            }

            // Keep the schedule IDs attached to their original employees. Swap
            // the shift/date slots only after checking each target date.
            $left = ['shift_id' => $second->shift_id, 'work_date' => $second->work_date->toDateString()];
            $right = ['shift_id' => $first->shift_id, 'work_date' => $first->work_date->toDateString()];
            $firstShift = $first->shift;
            $first->update($left);
            $second->update($right);
            $first->setRelation('shift', $second->shift);
            $second->setRelation('shift', $firstShift);
            $locked->schedule_history = [...$locked->schedule_history, 'after' => $pair->map($this->snapshot(...))->all()];

            return $this->recordDecision($locked, $actor, 'approved', $data['reason'], $ip);
        }, 5);
    }

    public function compatibleCandidates(WorkSchedule $source, Collection $candidates): Collection
    {
        if ($candidates->isEmpty()) {
            return $candidates;
        }
        $dates = $candidates->pluck('work_date')->push($source->work_date)->sort();
        $start = $dates->first()->toImmutable()->subDay()->toDateString();
        $end = $dates->last()->toImmutable()->addDay()->toDateString();
        $ids = $candidates->pluck('employee_id')->push($source->employee_id)->unique();
        $schedules = WorkSchedule::whereIn('employee_id', $ids)->whereBetween('work_date', [$start, $end])
            ->with('shift')->get()->groupBy('employee_id');
        $leave = LeaveRequest::whereIn('employee_id', $ids)->where('status', 'approved')
            ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->get()->groupBy('employee_id');

        return $candidates->filter(function (WorkSchedule $candidate) use ($source, $schedules, $leave) {
            if ($source->shift_id === $candidate->shift_id && $source->work_date->eq($candidate->work_date)) {
                return false;
            }
            try {
                foreach ([[$source, $candidate], [$candidate, $source]] as [$owned, $target]) {
                    $employee = $owned->employee_id;
                    $this->rules->assertNoApprovedLeave($employee, $owned->shift, $owned->work_date->toDateString(), $leave->get($employee, collect()));
                    $this->rules->assertAssignment($employee, $target->shift, $target->work_date->toDateString(),
                        $schedules->get($employee, collect())->where('id', '!=', $owned->id), false, $leave->get($employee, collect()));
                }

                return true;
            } catch (ValidationException) {
                return false;
            }
        })->values();
    }

    public function leaveSchedules(LeaveRequest $record, bool $lock = false): Collection
    {
        $start = $record->start_date->toDateString();
        $end = $record->end_date->toDateString();
        $range = $this->rules->leaveInterval($start, $end);
        $query = WorkSchedule::where('employee_id', $record->employee_id)
            ->where(fn ($q) => $q->where('status', '!=', 'cancelled')->orWhereHas('attendance')
                ->orWhereNotNull('check_in_time')->orWhereNotNull('check_out_time'))
            ->whereBetween('work_date', [$range[0]->subDay()->toDateString(), $end])
            ->with(['shift', 'attendance'])->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get()->filter(fn (WorkSchedule $row) => $this->rules->overlaps(
            $range, $this->rules->interval($row->shift, $row->work_date->toDateString()),
        ))->values();
    }

    private function assertNoLeaveAttendance(LeaveRequest $record): void
    {
        [$start, $end] = $this->rules->leaveInterval($record->start_date->toDateString(), $record->end_date->toDateString());
        $from = $start->utc()->toDateTimeString();
        $until = $end->utc()->toDateTimeString();
        $conflict = Attendance::where('employee_id', $record->employee_id)->where(fn ($q) => $q
            ->where(fn ($interval) => $interval->whereColumn('check_in_at', '<', 'check_out_at')
                ->where('check_in_at', '<', $until)->where('check_out_at', '>', $from))
            ->orWhere(fn ($open) => $open->whereNull('check_out_at')
                ->where('check_in_at', '>=', $from)->where('check_in_at', '<', $until))
            ->orWhere(fn ($invalid) => $invalid
                ->where(fn ($timestamps) => $timestamps->whereNull('check_in_at')->orWhereColumn('check_out_at', '<', 'check_in_at'))
                ->where(fn ($point) => $point
                    ->where(fn ($in) => $in->where('check_in_at', '>=', $from)->where('check_in_at', '<', $until))
                    ->orWhere(fn ($out) => $out->where('check_out_at', '>', $from)->where('check_out_at', '<=', $until)))))
            ->lockForUpdate()->first();
        if ($conflict) {
            $this->invalid('Có dữ liệu chấm công thực tế trong kỳ nghỉ cần đối soát.');
        }
    }

    public function leaveVersion(LeaveRequest $record, Collection $schedules): string
    {
        return $this->hash([$record->id, $record->status, $record->start_date->toDateString(), $record->end_date->toDateString(),
            $schedules->map(fn ($row) => [$this->clock->scheduleVersion($row), $row->attendance?->revision])->all()]);
    }

    public function exchangeVersion(ShiftExchangeRequest $record, Collection $pair): string
    {
        return $this->hash([$record->id, $record->status, $record->consent_version, $this->pairVersion($pair)]);
    }

    public function snapshot(WorkSchedule $row): array
    {
        return [
            'id' => $row->id, 'employee_id' => $row->employee_id, 'shift_id' => $row->shift_id,
            'store_id' => $row->store_id, 'work_date' => $row->work_date->toDateString(),
            'shift_name' => $row->shift->name, 'start_time' => $row->shift->start_time, 'end_time' => $row->shift->end_time,
            'status' => $row->status, 'attendance_version' => $row->attendance_version ?? 0,
        ];
    }

    private function pairVersion(Collection $pair): string
    {
        return $this->hash($pair->map(fn ($row) => [$this->clock->scheduleVersion($row), $row->attendance?->revision])->all());
    }

    private function hash(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }

    private function lockSchedules(array $ids): Collection
    {
        $locked = WorkSchedule::whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if (count(array_unique($ids)) !== 2 || $locked->count() !== 2) {
            $this->invalid('Cần hai lịch làm việc khác nhau và còn tồn tại.');
        }

        return collect($ids)->map(fn ($id) => $locked->get($id));
    }

    private function people(User $user, array $ids): array
    {
        $actorId = $user->employee?->id;
        $employees = Employee::whereKey(array_values(array_filter([...$ids, $actorId])))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $actor = User::lockForUpdate()->find($user->id);
        abort_unless($actor && $actor->session_version === (int) $user->session_version, 403);
        $actor->setRelation('employee', $employees->get($actorId));
        abort_unless(($actorId === null || $actor->employee?->user_id === $actor->id) && $actor->isEligibleForAccess(), 403);

        return [$actor, $employees];
    }

    private function lockReferences(Collection $pair): void
    {
        foreach ($pair->sortBy('id') as $schedule) {
            $schedule->setRelation('attendance', $schedule->attendance()->lockForUpdate()->first());
        }
        $shifts = Shift::withTrashed()->whereKey($pair->pluck('shift_id')->unique()->sort()->values()->all())
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        foreach ($pair as $schedule) {
            $schedule->setRelation('shift', $shifts->get($schedule->shift_id));
        }
    }

    private function preparePair(Collection $pair, Collection $employees): void
    {
        if (! $pair->first()->relationLoaded('shift')) {
            $this->lockReferences($pair);
        }
        [$first, $second] = $pair;
        if ($first->employee_id === $second->employee_id || $first->store_id !== $second->store_id) {
            $this->invalid('Chỉ đổi ca với một nhân viên khác cùng cửa hàng.');
        }
        if ($first->shift_id === $second->shift_id && $first->work_date->eq($second->work_date)) {
            $this->invalid('Hai lịch có cùng ngày và ca làm, không cần đổi ca.');
        }
        AssignmentReferences::lockStore($first->store_id);
        foreach ([[$first, $second], [$second, $first]] as [$owned, $target]) {
            $employee = $employees->get($owned->employee_id);
            if (! $employee?->is_active || $employee->store_id !== $owned->store_id || ! $employee->user?->isEmployee()
                || ! $owned->shift->is_active || $owned->shift->trashed() || $owned->shift->store_id !== $owned->store_id
                || $owned->status !== 'scheduled' || $this->rules->hasAttendance($owned)
                || $this->rules->interval($owned->shift, $owned->work_date->toDateString())[0]->lte($this->clock->now())) {
                $this->invalid('Nhân viên hoặc ca làm không còn đủ điều kiện đổi ca.');
            }
            $this->rules->assertNoApprovedLeave($employee->id, $owned->shift, $owned->work_date->toDateString());
            $date = $target->work_date->toImmutable();
            $existing = WorkSchedule::where('employee_id', $employee->id)->whereKeyNot($owned->id)
                ->whereBetween('work_date', [$date->subDay()->toDateString(), $date->addDay()->toDateString()])
                ->orderBy('id')->lockForUpdate()->with('shift')->get();
            $this->rules->assertAssignment($employee->id, $target->shift, $date->toDateString(), $existing);
        }
    }

    private function assertAvailablePair(Collection $pair): void
    {
        $ids = $pair->pluck('id');
        if (ShiftExchangeRequest::whereIn('status', ['pending', 'accepted'])
            ->where(fn ($q) => $q->whereIn('work_schedule_id', $ids)->orWhereIn('target_schedule_id', $ids))
            ->lockForUpdate()->first()) {
            $this->invalid('Đã có yêu cầu đổi ca đang xử lý cho lịch này.');
        }
    }

    private function recordDecision(LeaveRequest|ShiftExchangeRequest $record, User $actor, string $status, ?string $reason, ?string $ip): LeaveRequest|ShiftExchangeRequest
    {
        $before = $record->getOriginal('status');
        $record->status = $status;
        if ($status !== 'accepted') {
            $record->decided_at = $this->clock->now();
            $record->admin_note = $reason;
            $record->approved_by_id = $actor->id;
        }
        $record->save();
        AuditLog::create([
            'user_id' => $actor->id, 'action' => $record->getTable().'.'.$status, 'table_name' => $record->getTable(),
            'record_id' => $record->id, 'old_values' => ['status' => $before],
            'new_values' => ['status' => $status, 'reason' => $reason, 'schedule_history' => $record->schedule_history],
            'ip_address' => $ip,
        ]);

        return $record;
    }

    private function assertPending(LeaveRequest|ShiftExchangeRequest $record, array $allowed): void
    {
        if (! in_array($record->status, $allowed, true)) {
            $this->invalid('Không thể thực hiện thao tác với trạng thái hiện tại.');
        }
    }

    private function assertVersion(array $data, string $version): void
    {
        abort_unless(isset($data['version']) && hash_equals($version, $data['version']), 409, 'Dữ liệu đã thay đổi. Hãy tải lại yêu cầu.');
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['request' => $message]);
    }
}
