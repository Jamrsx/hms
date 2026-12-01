<?php

namespace App\Policies;

use App\Models\User;

/**
 * Room abilities. Only Front Office manages setup, marks rooms Occupied or checked out, raises urgent and
 * clears Out of order; Front Office and supervisors set Out of order and assign rooms.
 */
class RoomPolicy
{
    public function manageSetup(User $user): bool
    {
        return $user->isFrontOffice();
    }

    public function markOccupied(User $user): bool
    {
        return $user->isFrontOffice();
    }

    public function checkOut(User $user): bool
    {
        return $user->isFrontOffice();
    }

    public function setUrgent(User $user): bool
    {
        return $user->isFrontOffice();
    }

    public function setOutOfOrder(User $user): bool
    {
        return $user->isFrontOffice() || $user->isSupervisor();
    }

    public function clearOutOfOrder(User $user): bool
    {
        return $user->isFrontOffice();
    }

    public function assign(User $user): bool
    {
        return $user->isFrontOffice() || $user->isSupervisor();
    }

    public function unassign(User $user): bool
    {
        return $user->isFrontOffice() || $user->isSupervisor();
    }
}
