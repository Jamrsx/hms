<?php

namespace App\Actions\Requests;

use App\Enums\StaffRequestStatus;
use App\Models\StaffRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marks a Confirmed request Done. Who may do it is decided by StaffRequestPolicy before this runs.
 */
class CompleteStaffRequest
{
    public function handle(StaffRequest $request, User $actor): StaffRequest
    {
        return DB::transaction(function () use ($request, $actor) {
            $locked = StaffRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($locked->status !== StaffRequestStatus::Confirmed) {
                throw ValidationException::withMessages(['request' => 'Only a confirmed request can be marked done.']);
            }

            $locked->forceFill([
                'status' => StaffRequestStatus::Done,
                'done_by' => $actor->id,
                'done_at' => now(),
            ])->save();

            return $locked;
        });
    }
}
