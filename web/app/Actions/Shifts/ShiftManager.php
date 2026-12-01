<?php

namespace App\Actions\Shifts;

use App\Actions\Rooms\RoomWorkflow;
use App\Actions\Rooms\StatusRecorder;
use App\Enums\CleaningTaskStatus;
use App\Enums\StatusEvent;
use App\Exceptions\ShiftException;
use App\Models\CleaningTask;
use App\Models\Device;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\QueueReturned;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Time in / time out. Who may time whom lives here so every caller is protected: workers time themselves,
 * supervisors time their own housekeepers; Front Office times nobody.
 */
class ShiftManager
{
    public function __construct(private RoomWorkflow $workflow, private StatusRecorder $recorder) {}

    public function timeIn(User $worker, User $actor, ?Device $device = null): Shift
    {
        $this->authorize($worker, $actor);

        return DB::transaction(function () use ($worker, $actor, $device) {
            // Lock the worker so two concurrent time-ins serialize and only one opens a shift.
            $worker = User::query()->lockForUpdate()->findOrFail($worker->id);

            if (! $worker->is_active || ! ($worker->isHousekeeper() || $worker->isSupervisor())) {
                throw ShiftException::cannotWork($worker);
            }

            if ($worker->currentShift()->exists()) {
                throw ShiftException::alreadyOnShift($worker);
            }

            $shift = Shift::query()->forceCreate([
                'user_id' => $worker->id,
                'timed_in_at' => now(),
                'timed_in_by' => $actor->id,
                'timed_in_device_id' => $device?->id,
            ]);

            $this->recorder->record(StatusEvent::ShiftIn, $actor, subject: $worker);

            return $shift;
        });
    }

    public function timeOut(User $worker, User $actor, ?Device $device = null): Shift
    {
        $this->authorize($worker, $actor);

        return $this->end($worker, $actor, required: true, device: $device);
    }

    /**
     * Close the worker's open shift because the account is being deactivated. Needs no authorization of its
     * own: the caller has already authorized the deactivation. Returns null when the worker is not timed in.
     */
    public function forceEnd(User $worker, User $actor): ?Shift
    {
        return $this->end($worker, $actor, required: false);
    }

    private function authorize(User $worker, User $actor): void
    {
        $allowed = $actor->is($worker)
            || ($actor->isSupervisor() && $worker->isHousekeeper() && $worker->supervisor_id === $actor->id);

        if (! $allowed) {
            throw new AuthorizationException('You cannot time this person in or out.');
        }
    }

    private function end(User $worker, User $actor, bool $required, ?Device $device = null): ?Shift
    {
        $returned = [];

        $shift = DB::transaction(function () use ($worker, $actor, $required, $device, &$returned) {
            $worker = User::query()->lockForUpdate()->findOrFail($worker->id);
            $shift = $worker->currentShift()->first();

            if ($shift === null) {
                if ($required) {
                    throw ShiftException::notOnShift($worker);
                }

                return null;
            }

            $tasks = CleaningTask::query()
                ->where('housekeeper_id', $worker->id)
                ->whereIn('status', [CleaningTaskStatus::Assigned, CleaningTaskStatus::Cleaning])
                ->with('room')
                ->get();

            $cleaning = $tasks->firstWhere('status', CleaningTaskStatus::Cleaning);

            if ($cleaning !== null) {
                throw ShiftException::roomInProgress($cleaning->room->number);
            }

            foreach ($tasks as $task) {
                $this->workflow->unassign($task->room, $actor);
                $returned[] = $task->room->number;
            }

            $shift->forceFill([
                'timed_out_at' => now(),
                'timed_out_by' => $actor->id,
                'timed_out_device_id' => $device?->id,
            ])->save();
            $this->recorder->record(StatusEvent::ShiftOut, $actor, subject: $worker);

            return $shift;
        });

        $supervisor = $worker->supervisor;

        if ($returned !== [] && $supervisor?->is_active) {
            $supervisor->notify(new QueueReturned($worker->name, $returned));
        }

        return $shift;
    }
}
