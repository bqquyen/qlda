<?php

namespace App\Policies;

use App\Models\Shift;
use App\Models\User;

/**
 * Shift Policy
 *
 * Authorization rules for shift management:
 * - ADMIN: manage shifts across all stores
 * - MANAGER: manage permitted shifts within assigned stores
 * - EMPLOYEE: read only relevant assigned shift information
 */
class ShiftPolicy
{
    /**
     * Determine whether the user can view any shifts.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isManager();
    }

    /**
     * Determine whether the user can view the shift.
     */
    public function view(User $user, Shift $shift): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isManager()) {
            return $shift->store_id === $user->employee?->store_id;
        }

        // Employee can view shifts assigned to their schedules
        return $shift->workSchedules()
            ->where('employee_id', $user->employee?->id)
            ->exists();
    }

    /**
     * Determine whether the user can create shifts.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isManager();
    }

    /**
     * Determine whether the user can update the shift.
     */
    public function update(User $user, Shift $shift): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isManager()) {
            return $shift->store_id === $user->employee?->store_id;
        }

        // Employee can only update their own assigned shifts
        return $shift->workSchedules()
            ->where('employee_id', $user->employee?->id)
            ->exists();
    }

    /**
     * Determine whether the user can delete the shift.
     */
    public function delete(User $user, Shift $shift): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        // Managers can delete shifts in their store if not referenced by active schedules
        if ($user->isManager()) {
            return $shift->store_id === $user->employee?->store_id &&
                ! $shift->workSchedules()
                    ->where('status', 'scheduled')
                    ->exists();
        }

        return false;
    }

    /**
     * Determine whether the user can activate the shift.
     */
    public function activate(User $user, Shift $shift): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isManager()) {
            return $shift->store_id === $user->employee?->store_id;
        }

        return false;
    }

    /**
     * Determine whether the user can deactivate the shift.
     */
    public function deactivate(User $user, Shift $shift): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isManager()) {
            return $shift->store_id === $user->employee?->store_id;
        }

        return false;
    }
}