<?php

namespace App\Http\Requests\Setup;

use App\Models\Room;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateHotelSettingRequest extends FormRequest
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
            'address' => ['nullable', 'string', 'max:255'],
            'photo_areas' => ['nullable', 'string', 'max:500'],
        ];
    }
}
