<?php

namespace App\Actions\Requests;

use App\Enums\StaffRequestStatus;
use App\Models\StaffRequest;
use App\Models\User;
use App\Notifications\StaffRequestConfirmed;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The receiving side confirms an Open request (Open to Confirmed) and the sender is told. Who may confirm is
 * decided by StaffRequestPolicy before this runs.
 */
class ConfirmStaffRequest
{
    /**
     * Answers an Open request: confirms it, with an optional reply such as "OK, please pick up at Front Office",
     * or declines it with a reason. The sender sees the answer in the app or on the website.
     */
    public function handle(StaffRequest $request, User $actor, ?string $reply = null, bool $decline = false): StaffRequest
    {
        $reply = $reply !== null && trim($reply) !== '' ? trim($reply) : null;

        if ($decline && $reply === null) {
            throw ValidationException::withMessages(['reply' => 'Say why the request is declined.']);
        }

        $request = DB::transaction(function () use ($request, $actor, $reply, $decline) {
            $locked = StaffRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($locked->status !== StaffRequestStatus::Open) {
                throw ValidationException::withMessages(['request' => 'This request is no longer open.']);
            }

            // confirmed_by and confirmed_at record who answered and when, for a decline too.
            $locked->forceFill([
                'status' => $decline ? StaffRequestStatus::Declined : StaffRequestStatus::Confirmed,
                'reply' => $reply,
                'confirmed_by' => $actor->id,
                'confirmed_at' => now(),
            ])->save();

            return $locked;
        });

        $request->sender->notify(new StaffRequestConfirmed($request, $actor->name));

        return $request;
    }
}
