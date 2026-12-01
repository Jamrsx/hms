<?php

namespace App\Enums;

/**
 * The side of the hotel a request is addressed to. Housekeeping-side receivers are supervisors; Front Office
 * side receivers are Front Office users.
 */
enum RequestSide: string
{
    case FrontOffice = 'front_office';
    case Housekeeping = 'housekeeping';

    public function label(): string
    {
        return match ($this) {
            self::FrontOffice => 'Front Office',
            self::Housekeeping => 'Housekeeping',
        };
    }

    public function receiverRole(): Role
    {
        return match ($this) {
            self::FrontOffice => Role::FrontOffice,
            self::Housekeeping => Role::Supervisor,
        };
    }

    /**
     * Every role that may receive requests for this side. Front Office is the fallback receiver for
     * housekeeping (spec rule 11).
     *
     * @return list<Role>
     */
    public function receiverRoles(): array
    {
        return match ($this) {
            self::FrontOffice => [Role::FrontOffice],
            self::Housekeeping => [Role::Supervisor, Role::FrontOffice],
        };
    }
}
