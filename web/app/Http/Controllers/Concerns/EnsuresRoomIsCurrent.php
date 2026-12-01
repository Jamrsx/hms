<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\RoomStatus;
use App\Exceptions\RoomTransitionException;
use App\Models\Room;

/**
 * Room and task actions send the room status the page showed (`expected_status`). When the room has moved on
 * since, the action is refused as stale so the user refreshes instead of acting on an out-of-date screen.
 */
trait EnsuresRoomIsCurrent
{
    protected function ensureCurrent(Room $room, RoomStatus|string $expected): void
    {
        $expected = $expected instanceof RoomStatus ? $expected : RoomStatus::from($expected);

        if ($room->status !== $expected) {
            throw RoomTransitionException::stale($room);
        }
    }
}
