<?php

namespace Database\Factories;

use App\Models\Floor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Floor>
 */
class FloorFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Floor '.fake()->unique()->numberBetween(1, 9999),
            'sort_order' => fake()->numberBetween(0, 20),
        ];
    }
}
