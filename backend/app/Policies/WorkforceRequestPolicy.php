<?php

namespace App\Policies;

use App\Models\LeaveRequest;
use App\Models\ShiftExchangeRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class WorkforceRequestPolicy
{
    public function scope(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }
        if ($user->isManager()) {
            return $query->where('store_id', $user->employee->store_id);
        }

        $id = $user->employee->id;
        if ($query->getModel() instanceof LeaveRequest) {
            return $query->where('employee_id', $id);
        }

        return $query->where(fn (Builder $people) => $people->where('from_employee_id', $id)->orWhere('to_employee_id', $id));
    }

    public function view(User $user, LeaveRequest|ShiftExchangeRequest $record): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        if ($user->isManager()) {
            return $record->store_id === $user->employee->store_id;
        }

        $id = $user->employee->id;

        return $record instanceof LeaveRequest ? $id === $record->employee_id
            : in_array($id, [$record->from_employee_id, $record->to_employee_id], true);
    }

    public function review(User $user, LeaveRequest|ShiftExchangeRequest $record, iterable $schedules): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        if (! $user->isManager() || ! $this->view($user, $record)) {
            return false;
        }
        foreach ($schedules as $schedule) {
            if ($schedule->store_id !== $user->employee->store_id) {
                return false;
            }
        }

        return true;
    }
}
