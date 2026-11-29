<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\LeaveRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeaveRequest>
 */
class LeaveRequestFactory extends Factory
{
    protected $model = LeaveRequest::class;

    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'approved_by_id' => null,
            'leave_type' => $this->faker->randomElement(['annual', 'sick', 'personal']),
            'start_date' => fake()->dateTimeBetween('+1 week', '+3 weeks')->format('Y-m-d'),
            'end_date' => fake()->dateTimeBetween('+3 weeks', '+4 weeks')->format('Y-m-d'),
            'total_days' => $this->faker->numberBetween(1, 5),
            'reason' => fake()->sentence(),
            'status' => 'pending',
            'admin_note' => null,
        ];
    }
}