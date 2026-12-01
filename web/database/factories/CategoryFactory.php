<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Category '.fake()->unique()->numberBetween(1, 9999),
            'bed_type' => fake()->randomElement(['Single', 'Double', 'Twin', 'King']),
            'max_guests' => fake()->numberBetween(1, 4),
            'description' => null,
        ];
    }
}
