<?php

namespace App\Support;

use App\Enums\CleaningTaskStatus;
use App\Models\CleaningTask;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The worker rows the Housekeeping and Team screens show: who, since when, current room, last room, queue and
 * today's approved count. Callers pick and order the housekeepers; this runs a fixed number of queries however many.
 */
class HousekeeperRows
{
    /**
     * @param  Collection<int, User>  $housekeepers  with `supervisor:id,name` loaded, in the order to show
     * @return array<int, array<string, mixed>>
     */
    public function for(Collection $housekeepers): array
    {
        $ids = $housekeepers->pluck('id');

        $shifts = Shift::query()->open()->whereIn('user_id', $ids)->get()->keyBy('user_id');
        // One query each for open work, the latest finished room and today's approved count.
        $open = CleaningTask::query()->open()
            ->whereIn('housekeeper_id', $ids)
            ->with('room:id,number,is_urgent')
            ->get()
            ->groupBy('housekeeper_id');
        $finished = $this->latestFinished($ids);
        $doneToday = CleaningTask::query()
            ->whereIn('housekeeper_id', $ids)
            ->where('status', CleaningTaskStatus::Approved)
            ->where('finished_at', '>=', now()->startOfDay())
            ->selectRaw('housekeeper_id, count(*) as total')
            ->groupBy('housekeeper_id')
            ->pluck('total', 'housekeeper_id');

        return $housekeepers->map(function (User $housekeeper) use ($shifts, $open, $finished, $doneToday) {
            /** @var Collection<int, CleaningTask> $tasks */
            $tasks = $open->get($housekeeper->id, collect());
            $current = $tasks->firstWhere('status', CleaningTaskStatus::Cleaning);
            $last = $finished->get($housekeeper->id);
            $shift = $shifts->get($housekeeper->id);

            return [
                'id' => $housekeeper->id,
                'name' => $housekeeper->name,
                'supervisor' => $housekeeper->supervisor?->name,
                'onShift' => $shift !== null,
                'since' => $shift?->timed_in_at->toIso8601String(),
                'currentRoom' => $current ? [
                    'id' => $current->room->id,
                    'number' => $current->room->number,
                    'startedAt' => $current->started_at?->toIso8601String(),
                    'etaAt' => $current->eta_at?->toIso8601String(),
                ] : null,
                'lastRoom' => $last ? ['number' => $last->room->number, 'at' => $last->finished_at->toIso8601String()] : null,
                'queue' => $tasks
                    ->where('status', CleaningTaskStatus::Assigned)
                    ->sort(fn (CleaningTask $a, CleaningTask $b) => [$b->room->is_urgent, $a->assigned_at, $a->id] <=> [$a->room->is_urgent, $b->assigned_at, $b->id])
                    ->map(fn (CleaningTask $task) => $task->room->number)
                    ->values()
                    ->all(),
                'doneToday' => (int) ($doneToday[$housekeeper->id] ?? 0),
            ];
        })->values()->all();
    }

    /**
     * Each worker's latest finished task (ties on finished_at go to the higher id), by housekeeper id. A correlated
     * ORDER BY ... LIMIT 1 per worker walks the (housekeeper_id, finished_at, id) index instead of comparing every
     * pair of a worker's tasks.
     *
     * @param  Collection<int, int>  $ids
     * @return Collection<int, CleaningTask>
     */
    private function latestFinished(Collection $ids): Collection
    {
        $latest = User::query()->toBase()
            ->whereIn('users.id', $ids)
            ->selectSub(
                CleaningTask::query()->select('id')
                    ->whereColumn('housekeeper_id', 'users.id')
                    ->whereNotNull('finished_at')
                    ->orderByDesc('finished_at')
                    ->orderByDesc('id')
                    ->limit(1),
                'task_id',
            )
            ->pluck('task_id')
            ->filter();

        return CleaningTask::query()->whereIn('id', $latest)->with('room:id,number')->get()->keyBy('housekeeper_id');
    }
}
