<?php

namespace App\Enums;

enum StatusEvent: string
{
    case StatusChanged = 'status_changed';
    case Assigned = 'assigned';
    case Unassigned = 'unassigned';
    case Started = 'started';
    case EtaSet = 'eta_set';
    case Finished = 'finished';
    case Approved = 'approved';
    case SentBack = 'sent_back';
    case UrgentRaised = 'urgent_raised';
    case UrgentCleared = 'urgent_cleared';
    case Refused = 'refused';
    case ShiftIn = 'shift_in';
    case ShiftOut = 'shift_out';

    public function label(): string
    {
        return match ($this) {
            self::StatusChanged => 'Status changed',
            self::Assigned => 'Assigned',
            self::Unassigned => 'Unassigned',
            self::Started => 'Started',
            self::EtaSet => 'ETA set',
            self::Finished => 'Finished',
            self::Approved => 'Approved',
            self::SentBack => 'Sent back',
            self::UrgentRaised => 'Urgent request raised',
            self::UrgentCleared => 'Urgent request cleared',
            self::Refused => 'Refused service',
            self::ShiftIn => 'Timed in',
            self::ShiftOut => 'Timed out',
        };
    }
}
