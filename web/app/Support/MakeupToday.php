<?php

namespace App\Support;

use App\Enums\CleaningTaskStatus;
use App\Enums\CleaningTaskType;
use App\Models\CleaningTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Today's make-up rooms and where each stands: waiting for the housekeeper, being cleaned, waiting for
 * inspection, done, or declined by the guest. Shared by the Housekeeping and Team screens.
 */
class MakeupToday
{
    /** What Front Office and supervisors see for each task status. */
    private const LABELS = [
        'assigned' => 'Waiting',
        'cleaning' => 'Cleaning',
        'inspection' => 'Check it',
        'approved' => 'Done',
        'refused' => 'Guest declined',
        'cancelled' => 'Cancelled',
    ];

    /**
     * @param  User|null  $teamOf  only this supervisor's housekeepers
     * @return array<int, array<string, mixed>>
     */
    public static function rows(?User $teamOf = null): array
    {
        return CleaningTask::query()
            ->with(['room:id,number', 'housekeeper:id,name'])
            ->where('type', CleaningTaskType::StayOver)
            ->where('created_at', '>=', now()->startOfDay())
            ->where('status', '!=', CleaningTaskStatus::Cancelled)
            ->when($teamOf, fn (Builder $query, User $supervisor) => $query->whereIn(
                'housekeeper_id',
                User::query()->select('id')->where('supervisor_id', $supervisor->id),
            ))
            ->get()
            ->sortBy(fn (CleaningTask $task) => $task->room->number, SORT_NATURAL)
            ->map(fn (CleaningTask $task) => [
                'id' => $task->id,
                'roomId' => $task->room_id,
                'room' => $task->room->number,
                'housekeeper' => $task->housekeeper->name,
                'status' => $task->status->value,
                'label' => self::LABELS[$task->status->value] ?? $task->status->label(),
            ])
            ->values()
            ->all();
    }
}
