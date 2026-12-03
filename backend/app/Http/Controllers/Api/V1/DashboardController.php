<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Employee;
use App\Models\Store;
use App\Models\WorkSchedule;
use Illuminate\Http\Request;

class DashboardController extends BaseController
{
    public function show(Request $request)
    {
        $user = $request->user();
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];
        $schedules = WorkSchedule::where('work_date', $date)->where('status', '!=', 'cancelled');
        $stats = [];

        if ($user->isAdmin() || $user->isManager()) {
            $employees = Employee::query();
            $stores = Store::query();
            if ($user->isManager()) {
                $storeId = $user->employee?->store_id;
                $employees->where('store_id', $storeId);
                $stores->whereKey($storeId);
                $schedules->where('store_id', $storeId);
            }
            $stats = [
                'employees' => (clone $employees)->count(),
                'stores' => $stores->count(),
                'active' => (clone $employees)->where('is_active', true)->count(),
                'inactive' => $employees->where('is_active', false)->count(),
            ];
        } else {
            $schedules->where('employee_id', $user->employee?->id);
        }

        return $this->successResponse([...$stats, 'schedules' => $schedules->count()]);
    }
}
