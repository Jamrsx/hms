<?php

namespace App\Actions\Staff;

use App\Actions\Shifts\ShiftManager;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeactivateStaffAccount
{
    public function __construct(private ShiftManager $shifts) {}

    /**
     * Ends the target's open shift first (returning queued rooms). A room in progress blocks deactivation
     * and the whole transaction rolls back.
     */
    public function handle(User $actor, User $target): void
    {
        DB::transaction(function () use ($actor, $target) {
            $this->shifts->forceEnd($target, $actor);

            $target->forceFill([
                'is_active' => false,
                'deactivated_at' => now(),
            ])->save();

            DB::table('sessions')->where('user_id', $target->id)->delete();
            $target->tokens()->delete();
        });
    }
}
