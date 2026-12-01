<?php

namespace Database\Factories;

use App\Enums\RoomStatus;
use App\Models\Category;
use App\Models\Floor;
use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => (string) fake()->unique()->numberBetween(1, 99999),
            'floor_id' => Floor::factory(),
            'category_id' => Category::factory(),
            'status' => RoomStatus::Ready,
            'is_urgent' => false,
        ];
    }
}
