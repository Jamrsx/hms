<?php

namespace App\Actions\Rooms;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who may give rooms to which housekeeper (spec §7 rules 1, 2 and 11).
 *
 * The housekeeper must be active and timed in. Front Office assigns to anyone; a supervisor assigns to their
 * own team, or to a housekeeper whose own supervisor is not timed in. Nobody else assigns.
 */
class AssignmentRules
{
    public function canAssign(User $actor, User $housekeeper): bool
    {
        return $housekeeper->isHousekeeper()
            && $housekeeper->is_active
            && $housekeeper->isOnShift()
            && $this->covers($actor, $housekeeper);
    }

    /**
     * The housekeepers the actor may assign to right now, by name.
     *
     * @return Collection<int, User>
     */
    public function assignableFor(User $actor): Collection
    {
        if (! $actor->isFrontOffice() && ! $actor->isSupervisor()) {
            return new Collection;
        }

        return User::query()
            ->where('role', Role::Housekeeper)
            ->where('is_active', true)
            ->whereHas('currentShift')
            ->when($actor->isSupervisor(), fn (Builder $query) => $query->where(
                fn (Builder $query) => $query
                    ->where('supervisor_id', $actor->id)
                    ->orWhereDoesntHave('supervisor.currentShift'),
            ))
            ->orderBy('name')
            ->get();
    }

    /**
     * Whether the actor may act for the housekeeper's work regardless of shifts: Front Office always, a
     * supervisor for their own team or for a housekeeper whose own supervisor is not timed in.
     */
    public function covers(User $actor, User $housekeeper): bool
    {
        if ($actor->isFrontOffice()) {
            return true;
        }

        if (! $actor->isSupervisor()) {
            return false;
        }

        if ($housekeeper->supervisor_id === $actor->id) {
            return true;
        }

        return ! ($housekeeper->supervisor?->isOnShift() ?? false);
    }
}
