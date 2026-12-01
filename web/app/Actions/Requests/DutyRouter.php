<?php

namespace App\Actions\Requests;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Decides who is on duty to receive work (spec §7 rule 11). Only active users are ever returned.
 */
class DutyRouter
{
    /**
     * Active supervisors with an open shift; when none are timed in, every active Front Office user.
     *
     * @return Collection<int, User>
     */
    public function housekeepingRecipients(): Collection
    {
        $supervisors = $this->onShiftSupervisors();

        return $supervisors->isNotEmpty() ? $supervisors : $this->frontOfficeRecipients();
    }

    /**
     * The housekeeper's own supervisor if timed in, else every timed-in supervisor, else Front Office.
     *
     * @return Collection<int, User>
     */
    public function inspectionRecipients(?User $housekeeper = null): Collection
    {
        $own = $housekeeper?->supervisor;

        if ($own !== null && $own->is_active && $own->isOnShift()) {
            return collect([$own]);
        }

        return $this->housekeepingRecipients();
    }

    /**
     * @return Collection<int, User>
     */
    public function frontOfficeRecipients(): Collection
    {
        return User::query()->where('role', Role::FrontOffice)->where('is_active', true)->orderBy('id')->get()->toBase();
    }

    /**
     * @return Collection<int, User>
     */
    private function onShiftSupervisors(): Collection
    {
        return User::query()
            ->where('role', Role::Supervisor)
            ->where('is_active', true)
            ->whereHas('currentShift')
            ->orderBy('id')
            ->get()
            ->toBase();
    }
}
