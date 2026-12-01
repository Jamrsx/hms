<?php

namespace App\Support;

use App\Enums\CleaningTaskStatus;
use App\Enums\StatusEvent;
use App\Models\CleaningTask;
use App\Models\StatusRecord;
use Illuminate\Support\Collection;

/**
 * A supervisor's view of each housekeeper over the last 7 days including today (app timezone): rooms approved
 * per day, average total cleaning time per room and rooms sent back. Three queries however many housekeepers.
 */
class HousekeeperHistory
{
    public const DAYS = 7;

    /**
     * @param  Collection<int, int>  $housekeeperIds
     * @return array<int, array{roomsPerDay: array<int, array{date: string, count: int}>, avgMinutes: int|null, sendBacks: int}>
     */
    public function for(Collection $housekeeperIds): array
    {
        $from = now()->startOfDay()->subDays(self::DAYS - 1);

        $approved = CleaningTask::query()
            ->whereIn('housekeeper_id', $housekeeperIds)
            ->where('status', CleaningTaskStatus::Approved)
            ->where('finished_at', '>=', $from)
            ->get(['housekeeper_id', 'worked_seconds', 'finished_at'])
            ->groupBy('housekeeper_id');

        // sendBack() records the housekeeper as the record's subject, so this never guesses from the room.
        $sendBacks = StatusRecord::query()
            ->whereIn('subject_user_id', $housekeeperIds)
            ->where('event', StatusEvent::SentBack)
            ->where('created_at', '>=', $from)
            ->selectRaw('subject_user_id, count(*) as total')
            ->groupBy('subject_user_id')
            ->pluck('total', 'subject_user_id');

        return $housekeeperIds->mapWithKeys(function (int $id) use ($from, $approved, $sendBacks) {
            /** @var Collection<int, CleaningTask> $tasks */
            $tasks = $approved->get($id, collect());
            $perDay = $tasks->countBy(fn (CleaningTask $task) => $task->finished_at->toDateString());
            // Total working time per task: a sent-back room counts every start-to-finish, not just the last.
            $minutes = $tasks->map(fn (CleaningTask $task) => $task->worked_seconds / 60);

            return [$id => [
                'roomsPerDay' => collect(range(0, self::DAYS - 1))->map(function (int $offset) use ($from, $perDay) {
                    $date = $from->copy()->addDays($offset)->toDateString();

                    return ['date' => $date, 'count' => (int) ($perDay[$date] ?? 0)];
                })->all(),
                'avgMinutes' => $minutes->isEmpty() ? null : (int) round($minutes->avg()),
                'sendBacks' => (int) ($sendBacks[$id] ?? 0),
            ]];
        })->all();
    }
}
