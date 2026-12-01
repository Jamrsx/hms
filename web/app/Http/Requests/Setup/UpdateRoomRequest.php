<?php

namespace App\Http\Requests\Setup;

use App\Models\Room;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoomRequest extends FormRequest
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
            'floor_id' => ['required', 'integer', Rule::exists('floors', 'id')],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
