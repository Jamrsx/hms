<?php

namespace App\Enums;

enum Role: string
{
    case FrontOffice = 'front_office';
    case Supervisor = 'supervisor';
    case Housekeeper = 'housekeeper';

    public function label(): string
    {
        return match ($this) {
            self::FrontOffice => 'Front Office',
            self::Supervisor => 'Housekeeper Supervisor',
            self::Housekeeper => 'Housekeeper',
        };
    }
}
