<?php

namespace App\Support;

use App\Enums\CleaningTaskStatus;
use App\Enums\ProblemReportStatus;
use App\Enums\RequestSide;
use App\Enums\StaffRequestStatus;
use App\Models\CleaningTask;
use App\Models\ProblemReport;
use App\Models\StaffRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The red counts on the top menu: what is waiting for this Front Office user or supervisor.
 */
class NavBadges
{
    /**
     * @return array{inspections: int, problems: int, requests: int}|null
     */
    public static function for(?User $user): ?array
    {
        if ($user === null || ! ($user->isFrontOffice() || $user->isSupervisor())) {
            return null;
        }

        return [
            // A supervisor sees their own team's rooms first, as on the Inspections page.
            'inspections' => CleaningTask::query()
                ->where('status', CleaningTaskStatus::Inspection)
                ->when($user->isSupervisor(), fn (Builder $query) => $query->whereIn(
                    'housekeeper_id',
                    User::query()->select('id')->where('supervisor_id', $user->id),
                ))
                ->count(),
            'problems' => ProblemReport::query()->where('status', ProblemReportStatus::Open)->count(),
            'requests' => StaffRequest::query()
                ->where('status', StaffRequestStatus::Open)
                ->where('from_user_id', '!=', $user->id)
                ->where(fn (Builder $query) => $query
                    ->where('to_user_id', $user->id)
                    ->orWhere(fn (Builder $query) => $query
                        ->whereNull('to_user_id')
                        ->whereIn('to_side', collect(RequestSide::cases())
                            ->filter(fn (RequestSide $side) => in_array($user->role, $side->receiverRoles(), true))
                            ->map->value
                            ->all())))
                ->count(),
        ];
    }
}
