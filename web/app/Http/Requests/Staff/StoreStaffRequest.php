<?php

namespace App\Http\Requests\Staff;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        // A supervisor can only ever create housekeepers; any submitted role is ignored.
        if ($user->isSupervisor()) {
            return true;
        }

        $role = Role::tryFrom((string) $this->input('role'));

        // An unknown role is a validation error, not a permission one.
        return $role === null ? $user->can('viewStaff', User::class) : $user->can('create', [User::class, $role]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'role' => [$this->user()?->isSupervisor() ? 'nullable' : 'required', Rule::enum(Role::class)],
            'password' => ['required', 'string', Password::defaults()],
        ];
    }
}
