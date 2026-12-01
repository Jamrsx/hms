<?php

namespace App\Actions\Staff;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ChangeTemporaryPassword
{
    public function handle(User $user, string $password): void
    {
        if (Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'password' => __('Choose a password different from your temporary one.'),
            ]);
        }

        $user->forceFill(['password' => $password, 'must_change_password' => false])->save();
    }
}
