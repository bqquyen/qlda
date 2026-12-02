<?php

namespace App\Policies;

use App\Models\WorkSchedule;
use App\Models\User;

/**
 * Work Schedule Policy
 *
 * Authorization rules for work schedule management:
 * - ADMIN: manage all schedules
 * - MANAGER: manage schedules within assigned stores
 * - EMPLOYEE: view only their own schedule
 */
class WorkSchedulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isManager();
    }

    public function view(User $user, WorkSchedule $schedule): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isManager()) {
            return $schedule->store_id === $user->employee?->store_id;
        }

        // Employee can only view their own schedule
        return $schedule->employee_id === $user->employee?->id;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isManager();
    }

    public function update(User $user, WorkSchedule $schedule): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isManager()) {
            return $schedule->store_id === $user->employee?->store_id;
        }

        // Employee can only update their own schedule
        return $schedule->employee_id === $user->employee?->id;
    }

    public function delete(User $user, WorkSchedule $schedule): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        // Managers can delete schedules in their store
        if ($user->isManager()) {
            return $schedule->store_id === $user->employee?->store_id;
        }

        return false;
    }
}
