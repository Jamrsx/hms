<?php

namespace App\Policies;

use App\Actions\Rooms\AssignmentRules;
use App\Models\CleaningTask;
use App\Models\User;

/**
 * Cleaning task abilities. Front Office and supervisors inspect (approve or send back) any task (spec §7 rule 4).
 * Until the mobile app ships, a supervisor covering the housekeeper starts, re-times, finishes and refuses
 * on the housekeeper's behalf.
 */
class CleaningTaskPolicy
{
    public function __construct(private AssignmentRules $rules) {}

    public function inspect(User $user): bool
    {
        return $user->isFrontOffice() || $user->isSupervisor();
    }

    public function actOnBehalf(User $user, CleaningTask $task): bool
    {
        return $user->isSupervisor() && $this->rules->covers($user, $task->housekeeper);
    }
}
