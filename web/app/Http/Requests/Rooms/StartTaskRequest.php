<?php

namespace App\Http\Requests\Rooms;

use App\Enums\RoomStatus;
use App\Models\CleaningTask;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Start a cleaning task, or give a started one a new ETA, on the housekeeper's behalf.
 * The ETA must be at least 5 minutes and at most 8 hours from now.
 */
class StartTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        $task = $this->route('task');

        return $task instanceof CleaningTask && ($this->user()?->can('actOnBehalf', $task) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'expected_status' => ['required', Rule::enum(RoomStatus::class)],
            'eta' => [
                'required',
                'date',
                'after_or_equal:'.now()->addMinutes(5)->toIso8601String(),
                'before_or_equal:'.now()->addHours(8)->toIso8601String(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'eta.after_or_equal' => 'The ETA must be at least 5 minutes from now.',
            'eta.before_or_equal' => 'The ETA must be within 8 hours from now.',
        ];
    }

    public function eta(): Carbon
    {
        return Carbon::parse($this->string('eta')->toString())->setTimezone(config('app.timezone'));
    }
}
