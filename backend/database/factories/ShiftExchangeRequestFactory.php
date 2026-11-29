<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\ShiftExchangeRequest;
use App\Models\WorkSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShiftExchangeRequest>
 */
class ShiftExchangeRequestFactory extends Factory
{
    protected $model = ShiftExchangeRequest::class;

    public function definition(): array
    {
        return [
            'from_employee_id' => Employee::factory(),
            'to_employee_id' => Employee::factory(),
            'work_schedule_id' => WorkSchedule::factory(),
            'approved_by_id' => null,
            'reason' => fake()->sentence(),
            'status' => 'pending',
            'admin_note' => null,
        ];
    }
}