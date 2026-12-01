<?php

namespace App\Enums;

enum RoomStatus: string
{
    case Occupied = 'occupied';
    case Dirty = 'dirty';
    case Assigned = 'assigned';
    case Cleaning = 'cleaning';
    case Inspection = 'inspection';
    case Ready = 'ready';
    case OutOfOrder = 'out_of_order';

    public function label(): string
    {
        return match ($this) {
            self::Occupied => 'Occupied',
            self::Dirty => 'Dirty',
            self::Assigned => 'Assigned',
            self::Cleaning => 'Cleaning',
            self::Inspection => 'Inspection',
            self::Ready => 'Ready',
            self::OutOfOrder => 'Out of order',
        };
    }
}
