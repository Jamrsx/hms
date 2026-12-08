<?php

namespace App\Enums;

enum StaffRequestStatus: string
{
    case Open = 'open';
    case Confirmed = 'confirmed';
    case Done = 'done';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Confirmed => 'Confirmed',
            self::Done => 'Done',
            self::Declined => 'Declined',
        };
    }
}
