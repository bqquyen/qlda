<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Models\Position;

class PositionFactory extends Factory
{
    protected $model = Position::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->randomElement([
                'Quản lý',
                'Phục vụ',
                'Thu ngân',
                'Đầu bếp',
                'Phụ bếp',
            ]),
            'code' => $this->faker->unique()->bothify('POS??'),
            'base_salary' => $this->faker->randomElement([4000000, 5000000, 6000000, 7000000]),
            'hourly_rate' => $this->faker->randomElement([25000, 30000, 35000, 40000]),
            'description' => $this->faker->sentence(),
            'is_active' => true,
        ];
    }
}