<?php

namespace App\Http\Requests\Problems;

use App\Actions\Rooms\AssignmentRules;
use App\Models\ProblemReport;
use App\Models\Room;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * File a problem report: a room, a description and one to five photos. A supervisor may file it for a
 * housekeeper they cover.
 */
class StoreProblemReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ProblemReport::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'description' => ['required', 'string', 'max:1000'],
            'kind' => ['nullable', 'in:'.implode(',', array_keys(ProblemReport::KINDS))],
            'photos' => ['required', 'array', 'min:1', 'max:5'],
            // `image` is left out on purpose: it rejects HEIC. `mimes` checks the file's real type.
            'photos.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic', 'max:8192'],
            'on_behalf_of_id' => ['nullable', 'integer', 'exists:users,id'],
            'set_out_of_order' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || ! $this->filled('on_behalf_of_id')) {
                return;
            }

            $actor = $this->user();
            $housekeeper = $this->onBehalfOf();

            if (! $actor->isSupervisor() || ! $housekeeper?->isHousekeeper() || ! app(AssignmentRules::class)->covers($actor, $housekeeper)) {
                $validator->errors()->add('on_behalf_of_id', 'You can only report for a housekeeper you cover.');
            }
        }];
    }

    public function room(): Room
    {
        return Room::query()->findOrFail($this->integer('room_id'));
    }

    public function onBehalfOf(): ?User
    {
        return $this->filled('on_behalf_of_id') ? User::query()->find($this->integer('on_behalf_of_id')) : null;
    }
}
