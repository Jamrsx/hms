<?php

namespace App\Http\Requests\Rooms;

use App\Actions\Rooms\AssignmentRules;
use App\Enums\CleaningTaskType;
use App\Enums\Role;
use App\Enums\RoomStatus;
use App\Models\Room;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Assign one or more rooms to a housekeeper. `expected_status` maps each room id to the status the page showed.
 */
class AssignRoomsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('assign', Room::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'room_ids' => ['required', 'array', 'min:1'],
            'room_ids.*' => ['integer', 'distinct', Rule::exists('rooms', 'id')],
            'expected_status' => ['required', 'array'],
            'expected_status.*' => [Rule::enum(RoomStatus::class)],
            'housekeeper_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', Role::Housekeeper->value)],
            'type' => ['required', Rule::enum(CleaningTaskType::class)],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(AssignmentRules $rules): array
    {
        return [
            function (Validator $validator) {
                foreach ((array) $this->input('room_ids', []) as $id) {
                    if (! is_scalar($id) || ! array_key_exists((string) $id, (array) $this->input('expected_status', []))) {
                        $validator->errors()->add('expected_status', 'Every room needs the status the page showed.');

                        return;
                    }
                }
            },
            function (Validator $validator) use ($rules) {
                if ($validator->errors()->has('housekeeper_id')) {
                    return;
                }

                $housekeeper = $this->housekeeper();
                $message = match (true) {
                    ! $housekeeper->is_active => "{$housekeeper->name}'s account is deactivated.",
                    ! $housekeeper->isOnShift() => "{$housekeeper->name} isn't timed in.",
                    ! $rules->canAssign($this->user(), $housekeeper) => "{$housekeeper->name} isn't on your team.",
                    default => null,
                };

                if ($message !== null) {
                    $validator->errors()->add('housekeeper_id', $message);
                }
            },
        ];
    }

    public function housekeeper(): User
    {
        return User::query()->findOrFail($this->integer('housekeeper_id'));
    }

    public function taskType(): CleaningTaskType
    {
        return $this->enum('type', CleaningTaskType::class);
    }
}
