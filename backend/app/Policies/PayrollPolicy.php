<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class PayrollPolicy
{
    public function scope(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        if ($user->isManager()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('payrolls.employee_id', $user->employee->id)
            ->whereIn('payrolls.status', ['confirmed', 'paid']);
    }
}
