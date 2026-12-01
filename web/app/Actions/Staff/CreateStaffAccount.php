<?php

namespace App\Actions\Staff;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class CreateStaffAccount
{
    /**
     * @param  array{name: string, email: string, role: Role, password: string}  $data
     */
    public function handle(User $creator, array $data): User
    {
        $role = $creator->isSupervisor() ? Role::Housekeeper : $data['role'];

        if (! $creator->can('create', [User::class, $role])) {
            throw new AuthorizationException;
        }

        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);

        $user->forceFill([
            'role' => $role,
            'supervisor_id' => $role === Role::Housekeeper ? $creator->id : null,
            'is_active' => true,
            'must_change_password' => true,
        ])->save();

        return $user;
    }
}
