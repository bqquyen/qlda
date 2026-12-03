<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WorkSchedule;

class AttendancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isEligibleForAccess();
    }

    public function view(User $user, WorkSchedule $schedule): bool
    {
        return $user->isEligibleForAccess() && match (true) {
            $user->isAdmin() => true,
            $user->isManager() => $user->employee->store_id === $schedule->store_id,
            $user->isEmployee() => $user->employee->id === $schedule->employee_id,
            default => false,
        };
    }

    public function punch(User $user, WorkSchedule $schedule): bool
    {
        return $user->isEmployee() && $this->view($user, $schedule);
    }

    public function correct(User $user, WorkSchedule $schedule): bool
    {
        return ($user->isAdmin() || $user->isManager()) && $this->view($user, $schedule);
    }
}
