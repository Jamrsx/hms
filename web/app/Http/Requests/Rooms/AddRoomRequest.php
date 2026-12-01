<?php

namespace App\Http\Requests\Rooms;

use App\Models\Room;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add a room from the rooms board. The floor and category are given by name and may not exist yet.
 */
class AddRoomRequest extends FormRequest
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
            'floor' => ['required', 'string', 'max:100'],
            'number' => ['required', 'string', 'max:20', Rule::unique('rooms', 'number')],
            'category' => ['nullable', 'string', 'max:100'],
        ];
    }
}
