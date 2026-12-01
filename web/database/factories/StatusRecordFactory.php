<?php

namespace Database\Factories;

use App\Enums\RoomStatus;
use App\Enums\StatusEvent;
use App\Models\Room;
use App\Models\StatusRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StatusRecord>
 */
class StatusRecordFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'room_id' => Room::factory(),
            'user_id' => User::factory()->frontOffice(),
            'event' => StatusEvent::StatusChanged,
            'from_status' => RoomStatus::Ready,
            'to_status' => RoomStatus::Occupied,
        ];
    }
}
