<?php

namespace App\Http\Requests\Setup;

use App\Models\Room;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFloorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageSetup', Room::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:1000'],
            'housekeeper_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'housekeeper')->where('is_active', true)],
        ];
    }
}
