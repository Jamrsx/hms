<?php

namespace App\Policies;

use App\Enums\StaffRequestStatus;
use App\Models\StaffRequest;
use App\Models\User;

/**
 * Front Office and supervisors send and read requests. The receiving side (or the named person) confirms; the
 * sender never confirms their own. Once confirmed, the receiving side or the sender may mark it done.
 */
class StaffRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isFrontOffice() || $user->isSupervisor();
    }

    public function create(User $user): bool
    {
        return $user->isFrontOffice() || $user->isSupervisor();
    }

    public function confirm(User $user, StaffRequest $request): bool
    {
        return $request->status === StaffRequestStatus::Open
            && $request->from_user_id !== $user->id
            && $this->isReceiver($user, $request);
    }

    public function complete(User $user, StaffRequest $request): bool
    {
        return $request->status === StaffRequestStatus::Confirmed
            && ($request->from_user_id === $user->id || $this->isReceiver($user, $request));
    }

    private function isReceiver(User $user, StaffRequest $request): bool
    {
        return $request->to_user_id === $user->id || in_array($user->role, $request->to_side->receiverRoles(), true);
    }
}
