<?php

namespace App\Support;

use App\Enums\CleaningTaskStatus;
use App\Models\CleaningPhoto;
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
        return RoomCards::withOpenProblem(Room::query()->with([...RoomCards::eagerLoads(), 'openTask.photos']))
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
     * The task to approve or send back, with what the reviewer checks: time spent, ETA and the photos of this round.
     *
     * @return array<string, mixed>
     */
    private function task(CleaningTask $task): array
    {
        $photos = $task->photos
            ->filter(fn (CleaningPhoto $photo) => $photo->created_at >= $task->roundStartedAt())
            ->sortBy('id');

        // One row per area, so the reviewer sees "Bed before" next to "Bed after".
        $areas = [];
        foreach ($photos as $photo) {
            $name = $photo->area ?: 'Room';
            $key = mb_strtolower($name);
            $areas[$key] ??= ['area' => $name, 'before' => [], 'after' => []];
            $areas[$key][$photo->kind][] = ['id' => $photo->id, 'url' => route('cleaning-photos.show', $photo)];
        }

        $late = $task->eta_at !== null && $task->finished_at !== null && $task->finished_at->greaterThan($task->eta_at)
            ? (int) $task->eta_at->diffInMinutes($task->finished_at)
            : 0;

        return [
            'taskId' => $task->id,
            'taskType' => $task->type->value,
            'review' => [
                'startedAt' => $task->started_at?->toIso8601String(),
                'finishedAt' => $task->finished_at?->toIso8601String(),
                'etaAt' => $task->eta_at?->toIso8601String(),
                'workedMinutes' => intdiv($task->worked_seconds, 60),
                'lateMinutes' => $late,
                'sentBackBefore' => $task->send_back_note !== null,
                'areas' => array_values($areas),
            ],
        ];
    }
}
