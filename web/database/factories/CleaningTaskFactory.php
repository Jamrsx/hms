<?php

namespace Database\Factories;

use App\Enums\CleaningTaskStatus;
use App\Enums\CleaningTaskType;
use App\Enums\RoomStatus;
use App\Models\CleaningTask;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CleaningTask>
 */
class CleaningTaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'room_id' => Room::factory()->state(['status' => RoomStatus::Assigned]),
            'type' => CleaningTaskType::Checkout,
            'status' => CleaningTaskStatus::Assigned,
            'housekeeper_id' => User::factory()->housekeeper(),
            'assigned_by' => User::factory()->supervisor(),
            'assigned_at' => now(),
            'worked_seconds' => 0,
        ];
    }

    /**
     * An approved task that took $minutes of cleaning in total.
     */
    public function worked(int $minutes): static
    {
        return $this->state(fn () => [
            'status' => CleaningTaskStatus::Approved,
            'started_at' => now()->subMinutes($minutes),
            'finished_at' => now(),
            'worked_seconds' => $minutes * 60,
        ]);
    }

    public function stayOver(): static
    {
        return $this->state(fn () => ['type' => CleaningTaskType::StayOver]);
    }
}
