<?php

namespace App\Http\Requests\Rooms;

use App\Enums\RoomStatus;
use App\Models\CleaningTask;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Send an inspected room back to its housekeeper with a note saying what to fix.
 */
class SendBackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inspect', CleaningTask::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'expected_status' => ['required', Rule::enum(RoomStatus::class)],
            'note' => ['required', 'string', 'max:500'],
        ];
    }
}
