<?php

namespace App\Actions\Staff;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class ResetStaffPassword
{
    public function handle(User $actor, User $target, string $temporaryPassword): void
    {
        DB::transaction(function () use ($target, $temporaryPassword) {
            $target->forceFill([
                'password' => $temporaryPassword,
                'must_change_password' => true,
            ])->save();

            DB::table('sessions')->where('user_id', $target->id)->delete();
            $target->tokens()->delete();
        });
    }
}
