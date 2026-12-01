<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Staff account abilities. Front Office manages Front Office and supervisor accounts;
 * a supervisor manages only their own housekeepers.
 */
class UserPolicy
{
    public function viewStaff(User $actor): bool
    {
        return $actor->isFrontOffice() || $actor->isSupervisor();
    }

    public function create(User $actor, Role $role): bool
    {
        return match ($actor->role) {
            Role::FrontOffice => $role === Role::FrontOffice || $role === Role::Supervisor,
            Role::Supervisor => $role === Role::Housekeeper,
            default => false,
        };
    }

    public function update(User $actor, User $target): bool
    {
        return $this->manages($actor, $target);
    }

    public function deactivate(User $actor, User $target): bool
    {
        return $actor->isNot($target) && $this->manages($actor, $target);
    }

    public function reactivate(User $actor, User $target): bool
    {
        return $this->manages($actor, $target);
    }

    public function resetPassword(User $actor, User $target): bool
    {
        return $this->manages($actor, $target);
    }

    public function moveHousekeepers(User $actor): bool
    {
        return $actor->isFrontOffice();
    }

    private function manages(User $actor, User $target): bool
    {
        if ($actor->isFrontOffice()) {
            return $target->isFrontOffice() || $target->isSupervisor();
        }

        return $actor->isSupervisor()
            && $target->isHousekeeper()
            && $target->supervisor_id === $actor->id;
    }
}
