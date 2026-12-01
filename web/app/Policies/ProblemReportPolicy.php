<?php

namespace App\Policies;

use App\Models\ProblemReport;
use App\Models\User;

/**
 * Front Office and supervisors see and file problem reports; only Front Office resolves them or takes the
 * room out of order from a report later.
 */
class ProblemReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isFrontOffice() || $user->isSupervisor();
    }

    public function create(User $user): bool
    {
        return $user->isFrontOffice() || $user->isSupervisor();
    }

    public function resolve(User $user, ProblemReport $report): bool
    {
        return $user->isFrontOffice();
    }

    public function setOutOfOrder(User $user, ProblemReport $report): bool
    {
        return $user->isFrontOffice();
    }
}
