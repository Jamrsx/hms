<?php

namespace Database\Factories;

use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shift>
 */
class ShiftFactory extends Factory
{
    /**
     * An open shift timed in by the worker themselves.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->housekeeper(),
            'timed_in_at' => now(),
            'timed_in_by' => fn (array $attributes) => $attributes['user_id'],
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes) => [
            'timed_out_at' => now(),
            'timed_out_by' => $attributes['timed_in_by'],
        ]);
    }
}
