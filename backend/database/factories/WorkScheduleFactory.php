<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\Shift;
use App\Models\Store;
use App\Models\WorkSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkSchedule>
 */
class WorkScheduleFactory extends Factory
{
    protected $model = WorkSchedule::class;

    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'shift_id' => Shift::factory(),
            'store_id' => Store::factory(),
            'work_date' => fake()->dateTimeBetween('-2 weeks', '+2 weeks')->format('Y-m-d'),
            'check_in_time' => null,
            'check_out_time' => null,
            'status' => 'scheduled',
            'notes' => null,
        ];
    }
}