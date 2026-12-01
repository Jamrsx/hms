<?php

namespace App\Support;

use App\Enums\CleaningTaskStatus;
use App\Models\CleaningTask;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Rooms waiting for inspection, picked by their open task rather than by room status: a stay-over room stays
 * Occupied while its task is in Inspection. Shared by the Inspections and Housekeeping screens.
 */
class InspectionQueue
{
    /**
     * RoomCards with the task to approve or send back, in room number order.
     *
     * @param  User|null  $teamOf  only rooms cleaned by this supervisor's housekeepers
     * @return array<int, array<string, mixed>>
     */
    public function rooms(?User $teamOf = null): array
    {
        return RoomCards::withOpenProblem(Room::query()->with([...RoomCards::eagerLoads(), 'openTask']))
            ->whereHas('openTask', fn (Builder $task) => $task
                ->where('status', CleaningTaskStatus::Inspection)
                ->when($teamOf, fn (Builder $query, User $supervisor) => $query->whereIn(
                    'housekeeper_id',
                    User::query()->select('id')->where('supervisor_id', $supervisor->id),
                )))
            ->get()
            ->sortBy('number', SORT_NATURAL)
            ->map(fn (Room $room) => RoomCards::fromRoom($room) + $this->task($room->openTask))
            ->values()
            ->all();
    }

    /**
     * @return array{taskId: int, taskType: string}
     */
    private function task(CleaningTask $task): array
    {
        return ['taskId' => $task->id, 'taskType' => $task->type->value];
    }
}
