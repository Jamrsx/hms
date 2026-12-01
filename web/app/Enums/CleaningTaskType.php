<?php

namespace App\Enums;

enum CleaningTaskType: string
{
    case Checkout = 'checkout';
    case StayOver = 'stay_over';

    public function label(): string
    {
        return match ($this) {
            self::Checkout => 'Checkout',
            self::StayOver => 'Stay-over',
        };
    }
}
