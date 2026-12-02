<?php

namespace App\Http\Requests\Requests;

use App\Actions\Rooms\AssignmentRules;
use App\Enums\RequestSide;
use App\Models\Room;
use App\Models\StaffRequest;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Send a request to Front Office or housekeeping. A supervisor may send it for a housekeeper they cover;
 * Front Office never sends on behalf of anyone.
 */
class StoreStaffRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', StaffRequest::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'to_side' => ['required', Rule::enum(RequestSide::class)],
            'to_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'message' => ['required', 'string', 'max:500'],
            'on_behalf_of_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->filled('to_user_id')) {
                $person = $this->toUser();

                // A housekeeper can be named on the Housekeeping side: the request reaches their app.
                $allowed = $person->role === $this->side()->receiverRole()
                    || ($this->side() === RequestSide::Housekeeping && $person->isHousekeeper());

                if (! $person->is_active || ! $allowed || $person->is($this->user())) {
                    $validator->errors()->add('to_user_id', 'Choose someone on the side you are sending to.');
                }
            }

            if ($this->filled('on_behalf_of_id')) {
                $actor = $this->user();
                $housekeeper = $this->onBehalfOf();

                if (! $actor->isSupervisor() || ! $housekeeper?->isHousekeeper() || ! app(AssignmentRules::class)->covers($actor, $housekeeper)) {
                    $validator->errors()->add('on_behalf_of_id', 'You can only send for a housekeeper you cover.');
                }
            }
        }];
    }

    public function side(): RequestSide
    {
        return RequestSide::from($this->string('to_side')->toString());
    }

    public function room(): ?Room
    {
        return $this->filled('room_id') ? Room::query()->findOrFail($this->integer('room_id')) : null;
    }

    public function toUser(): ?User
    {
        return $this->filled('to_user_id') ? User::query()->find($this->integer('to_user_id')) : null;
    }

    public function onBehalfOf(): ?User
    {
        return $this->filled('on_behalf_of_id') ? User::query()->find($this->integer('on_behalf_of_id')) : null;
    }
}
