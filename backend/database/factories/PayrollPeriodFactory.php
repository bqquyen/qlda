<?php

namespace Database\Factories;

use App\Models\PayrollPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollPeriod>
 */
class PayrollPeriodFactory extends Factory
{
    protected $model = PayrollPeriod::class;

    public function definition(): array
    {
        return [
            'name' => 'Tháng ' . fake()->monthName . '/' . fake()->year(),
            'start_date' => fake()->firstDayOfMonth()->format('Y-m-d'),
            'end_date' => fake()->lastDayOfMonth()->format('Y-m-d'),
            'status' => 'open',
        ];
    }
}