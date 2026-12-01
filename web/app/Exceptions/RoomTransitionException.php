<?php

namespace App\Exceptions;

use App\Models\Room;
use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

/**
 * A room workflow action was refused. Rendered in bootstrap/app.php as a redirect back with a `room` error.
 */
class RoomTransitionException extends RuntimeException implements ShouldntReport
{
    /**
     * The room changed since the caller loaded it.
     */
    public static function stale(Room $room): self
    {
        return new self("Room {$room->number} changed — refresh and try again.");
    }

    /**
     * The action is not allowed from the room's current status.
     */
    public static function notAllowed(Room $room, string $action): self
    {
        return new self("Room {$room->number} can't be {$action} while {$room->status->label()}.");
    }
}
