<?php

namespace Database\Factories;

use App\Models\Payroll;
use App\Models\PayrollDetail;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollDetail>
 */
class PayrollDetailFactory extends Factory
{
    protected $model = PayrollDetail::class;

    public function definition(): array
    {
        return [
            'payroll_id' => Payroll::factory(),
            'description' => fake()->sentence(),
            'amount' => $this->faker->numberBetween(100000, 1000000),
            'type' => $this->faker->randomElement(['earning', 'deduction']),
        ];
    }
}