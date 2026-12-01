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
    public function handle(StaffRequest $request, User $actor): StaffRequest
    {
        $request = DB::transaction(function () use ($request, $actor) {
            $locked = StaffRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($locked->status !== StaffRequestStatus::Open) {
                throw ValidationException::withMessages(['request' => 'This request is no longer open.']);
            }

            $locked->forceFill([
                'status' => StaffRequestStatus::Confirmed,
                'confirmed_by' => $actor->id,
                'confirmed_at' => now(),
            ])->save();

            return $locked;
        });

        $request->sender->notify(new StaffRequestConfirmed($request, $actor->name));

        return $request;
    }
}
