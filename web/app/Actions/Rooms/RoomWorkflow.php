<?php

namespace App\Actions\Rooms;

use App\Enums\CleaningTaskStatus;
use App\Enums\CleaningTaskType;
use App\Enums\RoomStatus;
use App\Enums\StatusEvent;
use App\Exceptions\RoomTransitionException;
use App\Models\CleaningTask;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The only place that changes a room's status, its cleaning tasks and its urgent flag.
 *
 * Every method runs in one transaction: it re-reads the room (and task) with a row lock, rejects the call as
 * stale when the caller's copy no longer matches the database, checks the transition is allowed, applies it and
 * writes the status record. Methods return the fresh, locked instances; the instances passed in are not changed.
 */
class RoomWorkflow
{
    /**
     * Room attributes reset when cleaning work on the room ends (approved, or the room set Out of order).
     */
    private const RELEASED = [
        'current_housekeeper_id' => null,
        'eta_at' => null,
        'is_urgent' => false,
        'urgent_raised_by' => null,
        'urgent_raised_at' => null,
        'urgent_note' => null,
        'urgent_until' => null,
    ];

    public function __construct(private StatusRecorder $recorder) {}

    public function markOccupied(Room $room, User $actor): Room
    {
        return DB::transaction(function () use ($room, $actor) {
            $room = $this->lockRoom($room, [RoomStatus::Ready], 'marked occupied');

            return $this->changeStatus($room, RoomStatus::Occupied, $actor);
        });
    }

    public function checkOut(Room $room, User $actor): Room
    {
        return DB::transaction(function () use ($room, $actor) {
            $room = $this->lockRoom($room, [RoomStatus::Occupied], 'checked out');
            $this->cancelOpenTask($room);
            $room->current_housekeeper_id = null;
            $room->eta_at = null;

            return $this->changeStatus($room, RoomStatus::Dirty, $actor);
        });
    }

    public function assign(Room $room, User $housekeeper, User $actor, CleaningTaskType $type = CleaningTaskType::Checkout): CleaningTask
    {
        return DB::transaction(function () use ($room, $housekeeper, $actor, $type) {
            $allowed = $type === CleaningTaskType::Checkout ? [RoomStatus::Dirty, RoomStatus::Assigned] : [RoomStatus::Occupied];
            $room = $this->lockRoom($room, $allowed, 'assigned');
            $task = $this->lockedOpenTask($room);

            if ($task !== null) {
                if ($task->type !== $type || $task->status !== CleaningTaskStatus::Assigned) {
                    throw RoomTransitionException::notAllowed($room, 'assigned');
                }

                return $this->reassign($room, $task, $housekeeper, $actor);
            }

            if ($room->status === RoomStatus::Assigned) {
                throw RoomTransitionException::notAllowed($room, 'assigned');
            }

            $task = new CleaningTask;
            $task->forceFill([
                'room_id' => $room->id,
                'type' => $type,
                'status' => CleaningTaskStatus::Assigned,
                'housekeeper_id' => $housekeeper->id,
                'assigned_by' => $actor->id,
                'assigned_at' => now(),
            ])->save();
            $task->setRelation('housekeeper', $housekeeper);

            return $this->moveRoomWithTask($task, $room, StatusEvent::Assigned, $actor, null, null, [
                'current_housekeeper_id' => $housekeeper->id,
            ]);
        });
    }

    public function unassign(Room $room, User $actor, ?string $note = null): void
    {
        DB::transaction(function () use ($room, $actor, $note) {
            $room = $this->lockRoom($room, [RoomStatus::Assigned, RoomStatus::Occupied], 'unassigned');
            $task = $this->lockedOpenTask($room);

            if ($task === null || $task->status !== CleaningTaskStatus::Assigned) {
                throw RoomTransitionException::notAllowed($room, 'unassigned');
            }

            $task->forceFill(['status' => CleaningTaskStatus::Cancelled])->save();

            $this->moveRoomWithTask($task, $room, StatusEvent::Unassigned, $actor, null, $note, [
                'status' => $task->type === CleaningTaskType::Checkout ? RoomStatus::Dirty : $room->status,
                'current_housekeeper_id' => null,
            ]);
        });
    }

    public function start(CleaningTask $task, CarbonInterface $eta, User $actor, ?User $onBehalfOf = null): CleaningTask
    {
        $eta = $this->inHotelTime($eta);

        return DB::transaction(function () use ($task, $eta, $actor, $onBehalfOf) {
            [$task, $room] = $this->lockTask($task, [CleaningTaskStatus::Assigned], 'started');

            $task->forceFill(['status' => CleaningTaskStatus::Cleaning, 'started_at' => now(), 'eta_at' => $eta])->save();

            return $this->moveRoomWithTask($task, $room, StatusEvent::Started, $actor, $onBehalfOf, 'ETA '.$eta->format('H:i'), ['eta_at' => $eta]);
        });
    }

    public function updateEta(CleaningTask $task, CarbonInterface $eta, User $actor, ?User $onBehalfOf = null): CleaningTask
    {
        $eta = $this->inHotelTime($eta);

        return DB::transaction(function () use ($task, $eta, $actor, $onBehalfOf) {
            [$task, $room] = $this->lockTask($task, [CleaningTaskStatus::Cleaning], 'given a new ETA');

            $task->forceFill(['eta_at' => $eta])->save();

            return $this->moveRoomWithTask($task, $room, StatusEvent::EtaSet, $actor, $onBehalfOf, 'ETA '.$eta->format('H:i'), ['eta_at' => $eta]);
        });
    }

    /**
     * Laravel saves a datetime with the Carbon's own wall-clock time, so an ETA that arrives in UTC
     * (an ISO string ending in Z) is moved to the app time zone before it is stored or written into a note.
     */
    private function inHotelTime(CarbonInterface $eta): CarbonInterface
    {
        return $eta->copy()->setTimezone(config('app.timezone'));
    }

    public function finish(CleaningTask $task, User $actor, ?User $onBehalfOf = null): CleaningTask
    {
        return DB::transaction(function () use ($task, $actor, $onBehalfOf) {
            [$task, $room] = $this->lockTask($task, [CleaningTaskStatus::Cleaning], 'finished');

            // Send-backs overwrite started_at and finished_at, so total working time is kept in worked_seconds.
            $finishedAt = now();
            $worked = $task->started_at === null ? 0 : max(0, $task->started_at->diffInSeconds($finishedAt, false));
            $task->forceFill([
                'status' => CleaningTaskStatus::Inspection,
                'finished_at' => $finishedAt,
                'worked_seconds' => $task->worked_seconds + (int) $worked,
            ])->save();

            return $this->moveRoomWithTask($task, $room, StatusEvent::Finished, $actor, $onBehalfOf, null, ['eta_at' => null]);
        });
    }

    public function approve(CleaningTask $task, User $actor): CleaningTask
    {
        return DB::transaction(function () use ($task, $actor) {
            [$task, $room] = $this->lockTask($task, [CleaningTaskStatus::Inspection], 'approved');

            $task->forceFill(['status' => CleaningTaskStatus::Approved, 'inspected_by' => $actor->id, 'inspected_at' => now()])->save();

            return $this->moveRoomWithTask($task, $room, StatusEvent::Approved, $actor, null, null, [
                'status' => $task->type === CleaningTaskType::Checkout ? RoomStatus::Ready : $room->status,
            ] + self::RELEASED);
        });
    }

    public function sendBack(CleaningTask $task, User $actor, string $note): CleaningTask
    {
        if (trim($note) === '') {
            throw new InvalidArgumentException('A note is required to send a room back.');
        }

        return DB::transaction(function () use ($task, $actor, $note) {
            [$task, $room] = $this->lockTask($task, [CleaningTaskStatus::Inspection], 'sent back');

            $task->forceFill([
                'status' => CleaningTaskStatus::Assigned,
                'send_back_note' => $note,
                'inspected_by' => $actor->id,
                'inspected_at' => now(),
            ])->save();

            return $this->moveRoomWithTask($task, $room, StatusEvent::SentBack, $actor, null, $note);
        });
    }

    public function refuse(CleaningTask $task, User $actor, ?User $onBehalfOf = null): CleaningTask
    {
        return DB::transaction(function () use ($task, $actor, $onBehalfOf) {
            [$task, $room] = $this->lockTask($task, [CleaningTaskStatus::Assigned, CleaningTaskStatus::Cleaning], 'marked as refused service');

            if ($task->type !== CleaningTaskType::StayOver) {
                throw RoomTransitionException::notAllowed($room, 'marked as refused service');
            }

            $task->forceFill(['status' => CleaningTaskStatus::Refused, 'refused_at' => now()])->save();

            return $this->moveRoomWithTask($task, $room, StatusEvent::Refused, $actor, $onBehalfOf, null, [
                'current_housekeeper_id' => null,
                'eta_at' => null,
            ]);
        });
    }

    public function raiseUrgent(Room $room, User $actor, ?string $note = null, ?CarbonInterface $until = null): Room
    {
        return $this->setUrgent($room, $actor, true, $note, $until);
    }

    public function clearUrgent(Room $room, User $actor): Room
    {
        return $this->setUrgent($room, $actor, false);
    }

    public function setOutOfOrder(Room $room, User $actor, ?string $note): Room
    {
        return DB::transaction(function () use ($room, $actor, $note) {
            $allowed = [RoomStatus::Occupied, RoomStatus::Dirty, RoomStatus::Assigned, RoomStatus::Inspection, RoomStatus::Ready];
            $room = $this->lockRoom($room, $allowed, 'set Out of order');
            $this->cancelOpenTask($room);
            $room->forceFill(self::RELEASED);

            return $this->changeStatus($room, RoomStatus::OutOfOrder, $actor, $note);
        });
    }

    public function clearOutOfOrder(Room $room, User $actor, RoomStatus $to): Room
    {
        return DB::transaction(function () use ($room, $actor, $to) {
            $room = $this->lockRoom($room, [RoomStatus::OutOfOrder], "returned to {$to->label()}");

            if (! in_array($to, [RoomStatus::Dirty, RoomStatus::Ready], true)) {
                throw RoomTransitionException::notAllowed($room, "returned to {$to->label()}");
            }

            return $this->changeStatus($room, $to, $actor);
        });
    }

    private function setUrgent(Room $room, User $actor, bool $urgent, ?string $note = null, ?CarbonInterface $until = null): Room
    {
        return DB::transaction(function () use ($room, $actor, $urgent, $note, $until) {
            $room = $this->lockRoom(
                $room,
                [RoomStatus::Dirty, RoomStatus::Assigned, RoomStatus::Cleaning],
                $urgent ? 'marked urgent' : 'cleared of urgent',
            );

            $details = [
                'urgent_note' => $urgent ? $note : null,
                'urgent_until' => $urgent && $until !== null ? $this->inHotelTime($until) : null,
            ];

            // Already urgent: only the reason or the time it is needed by can change.
            if ($room->is_urgent === $urgent) {
                if ($urgent) {
                    $room->forceFill($details)->save();
                }

                return $room;
            }

            $room->forceFill([
                'is_urgent' => $urgent,
                'urgent_raised_by' => $urgent ? $actor->id : null,
                'urgent_raised_at' => $urgent ? now() : null,
                ...$details,
            ])->save();

            $this->recorder->record($urgent ? StatusEvent::UrgentRaised : StatusEvent::UrgentCleared, $actor, $room, note: $urgent ? $note : null);

            return $room;
        });
    }

    /**
     * Moves a room whose open task is Assigned (same type and housekeeper rules) to another housekeeper.
     */
    private function reassign(Room $room, CleaningTask $task, User $housekeeper, User $actor): CleaningTask
    {
        if ($task->housekeeper_id === $housekeeper->id) {
            return $task->setRelation('room', $room);
        }

        $previous = $task->housekeeper;
        // The new housekeeper starts from nothing: not credited with the previous one's work or last room.
        $task->forceFill([
            'housekeeper_id' => $housekeeper->id,
            'assigned_by' => $actor->id,
            'assigned_at' => now(),
            'started_at' => null,
            'finished_at' => null,
            'worked_seconds' => 0,
        ])->save();
        $room->current_housekeeper_id = $housekeeper->id;
        $room->save();

        $this->recorder->record(StatusEvent::Unassigned, $actor, $room, subject: $previous);
        $this->recorder->record(StatusEvent::Assigned, $actor, $room, subject: $housekeeper);

        return $task->setRelation('room', $room);
    }

    /**
     * Applies room changes after a task step and records it (from/to only when the room's status changed).
     * A checkout room follows the task's status unless `status` is given; a stay-over room stays Occupied.
     *
     * @param  array<string, mixed>  $roomChanges
     */
    private function moveRoomWithTask(CleaningTask $task, Room $room, StatusEvent $event, User $actor, ?User $onBehalfOf, ?string $note, array $roomChanges = []): CleaningTask
    {
        $from = $room->status;
        if ($task->type === CleaningTaskType::Checkout && ! array_key_exists('status', $roomChanges)) {
            $roomChanges['status'] = $this->roomStatusFor($task) ?? $from;
        }
        $room->forceFill($roomChanges)->save();
        $changed = $from !== $room->status;

        $this->recorder->record($event, $actor, $room, $changed ? $from : null, $changed ? $room->status : null, $task->housekeeper, $onBehalfOf, $note);

        return $task->setRelation('room', $room);
    }

    private function changeStatus(Room $room, RoomStatus $to, User $actor, ?string $note = null): Room
    {
        $from = $room->status;
        $room->status = $to;
        $room->save();

        $this->recorder->record(StatusEvent::StatusChanged, $actor, $room, $from, $to, note: $note);

        return $room;
    }

    /**
     * @param  list<RoomStatus>  $allowed
     */
    private function lockRoom(Room $room, array $allowed, string $action): Room
    {
        $locked = Room::query()->lockForUpdate()->findOrFail($room->id);

        if ($locked->status !== $room->status) {
            throw RoomTransitionException::stale($locked);
        }

        if (! in_array($locked->status, $allowed, true)) {
            throw RoomTransitionException::notAllowed($locked, $action);
        }

        return $locked;
    }

    /**
     * @param  list<CleaningTaskStatus>  $allowed
     * @return array{CleaningTask, Room}
     */
    private function lockTask(CleaningTask $task, array $allowed, string $action): array
    {
        $room = Room::query()->lockForUpdate()->findOrFail($task->room_id);
        $locked = CleaningTask::query()->lockForUpdate()->findOrFail($task->id);

        if ($locked->status !== $task->status) {
            throw RoomTransitionException::stale($room);
        }

        if (! in_array($locked->status, $allowed, true)) {
            throw RoomTransitionException::notAllowed($room, $action);
        }

        $expected = $locked->type === CleaningTaskType::Checkout ? $this->roomStatusFor($locked) : RoomStatus::Occupied;
        if ($room->status !== $expected) {
            throw RoomTransitionException::stale($room);
        }

        return [$locked, $room];
    }

    private function lockedOpenTask(Room $room): ?CleaningTask
    {
        return CleaningTask::query()->whereBelongsTo($room)->open()->lockForUpdate()->first();
    }

    private function cancelOpenTask(Room $room): void
    {
        $this->lockedOpenTask($room)?->forceFill(['status' => CleaningTaskStatus::Cancelled])->save();
    }

    /**
     * The room status that matches an open checkout task's status.
     */
    private function roomStatusFor(CleaningTask $task): ?RoomStatus
    {
        return match ($task->status) {
            CleaningTaskStatus::Assigned => RoomStatus::Assigned,
            CleaningTaskStatus::Cleaning => RoomStatus::Cleaning,
            CleaningTaskStatus::Inspection => RoomStatus::Inspection,
            default => null,
        };
    }
}
