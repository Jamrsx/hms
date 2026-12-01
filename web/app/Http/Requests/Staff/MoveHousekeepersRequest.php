<?php

namespace App\Http\Requests\Staff;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveHousekeepersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('moveHousekeepers', User::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'housekeeper_ids' => ['required', 'array', 'min:1'],
            'housekeeper_ids.*' => ['integer', Rule::exists('users', 'id')->where('role', Role::Housekeeper->value)],
            'supervisor_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', Role::Supervisor->value)->where('is_active', true)],
        ];
    }
}
