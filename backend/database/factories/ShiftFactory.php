<?php

namespace Database\Factories;

use App\Models\Position;
use App\Models\Shift;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shift>
 */
class ShiftFactory extends Factory
{
    protected $model = Shift::class;

    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'position_id' => Position::factory(),
            'name' => $this->faker->randomElement(['Ca sáng', 'Ca chiều', 'Ca tối']),
            'code' => $this->faker->unique()->bothify('SH??'),
            'start_time' => $this->faker->randomElement(['06:00:00', '14:00:00', '22:00:00']),
            'end_time' => $this->faker->randomElement(['14:00:00', '22:00:00', '06:00:00']),
            'break_minutes' => $this->faker->randomElement([0, 15, 30]),
            'is_active' => true,
        ];
    }
}