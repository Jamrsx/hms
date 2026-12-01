<?php

namespace App\Enums;

enum CleaningTaskStatus: string
{
    case Assigned = 'assigned';
    case Cleaning = 'cleaning';
    case Inspection = 'inspection';
    case Approved = 'approved';
    case Cancelled = 'cancelled';
    case Refused = 'refused';

    /**
     * The statuses of a task that is still in progress. A room has at most one such task.
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Assigned, self::Cleaning, self::Inspection];
    }

    public function label(): string
    {
        return match ($this) {
            self::Assigned => 'Assigned',
            self::Cleaning => 'Cleaning',
            self::Inspection => 'Inspection',
            self::Approved => 'Approved',
            self::Cancelled => 'Cancelled',
            self::Refused => 'Refused',
        };
    }
}
