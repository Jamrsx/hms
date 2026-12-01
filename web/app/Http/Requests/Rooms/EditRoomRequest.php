<?php

namespace App\Http\Requests\Rooms;

use App\Models\Room;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edit a room's details from its panel. The floor and category are given by name and may not exist yet.
 */
class EditRoomRequest extends FormRequest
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
            'number' => ['required', 'string', 'max:20', Rule::unique('rooms', 'number')->ignore($this->route('room'))],
            'floor' => ['required', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
