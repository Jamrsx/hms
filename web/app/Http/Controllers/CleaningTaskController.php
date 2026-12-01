<?php

namespace App\Http\Controllers;

use App\Actions\Requests\DutyRouter;
use App\Actions\Rooms\RoomWorkflow;
use App\Enums\CleaningTaskType;
use App\Enums\RoomStatus;
use App\Http\Controllers\Concerns\EnsuresRoomIsCurrent;
use App\Http\Requests\Rooms\SendBackRequest;
use App\Http\Requests\Rooms\StartTaskRequest;
use App\Models\CleaningTask;
use App\Models\User;
use App\Notifications\RoomReadyForInspection;
use App\Notifications\RoomSentBack;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

/**
 * Cleaning task steps. Inspection (approve, send back) is Front Office or supervisor work; start, ETA,
 * finish and refuse are done by a supervisor on the housekeeper's behalf until the mobile app ships.
 */
class CleaningTaskController extends Controller
{
    use EnsuresRoomIsCurrent;

    public function __construct(private RoomWorkflow $workflow, private DutyRouter $router) {}

    public function start(StartTaskRequest $request, CleaningTask $task): RedirectResponse
    {
        $this->ensureCurrent($task->room, $request->validated('expected_status'));

        $this->workflow->start($task, $request->eta(), $request->user(), $task->housekeeper);

        return $this->backWithSuccess("Cleaning started in room {$task->room->number} for {$task->housekeeper->name}.");
    }

    public function eta(StartTaskRequest $request, CleaningTask $task): RedirectResponse
    {
        $this->ensureCurrent($task->room, $request->validated('expected_status'));

        $this->workflow->updateEta($task, $request->eta(), $request->user(), $task->housekeeper);

        return $this->backWithSuccess("ETA updated for room {$task->room->number}.");
    }

    public function finish(Request $request, CleaningTask $task): RedirectResponse
    {
        Gate::authorize('actOnBehalf', $task);
        $this->ensureCurrent($task->room, $this->expectedStatus($request));

        $task = $this->workflow->finish($task, $request->user(), $task->housekeeper);
        $task->load('housekeeper.supervisor');

        Notification::send(
            $this->router->inspectionRecipients($task->housekeeper),
            new RoomReadyForInspection($task->room, $task->housekeeper->name),
        );

        return $this->backWithSuccess("Cleaning finished in room {$task->room->number}. It is waiting for inspection.");
    }

    public function refuse(Request $request, CleaningTask $task): RedirectResponse
    {
        Gate::authorize('actOnBehalf', $task);
        $this->ensureCurrent($task->room, $this->expectedStatus($request));

        $this->workflow->refuse($task, $request->user(), $task->housekeeper);

        return $this->backWithSuccess("Refused / DND recorded for room {$task->room->number}.");
    }

    public function approve(Request $request, CleaningTask $task): RedirectResponse
    {
        Gate::authorize('inspect', CleaningTask::class);
        $this->ensureCurrent($task->room, $this->expectedStatus($request));

        $this->workflow->approve($task, $request->user());

        return $this->backWithSuccess($task->type === CleaningTaskType::Checkout
            ? "Room {$task->room->number} approved. It is now Ready."
            : "Stay-over clean approved for room {$task->room->number}.");
    }

    public function sendBack(SendBackRequest $request, CleaningTask $task): RedirectResponse
    {
        $this->ensureCurrent($task->room, $request->validated('expected_status'));

        $task = $this->workflow->sendBack($task, $request->user(), $request->validated('note'));
        $task->load('housekeeper');

        Notification::send(
            $this->sentBackRecipients($task),
            new RoomSentBack($task->room, $request->user()->name, $request->validated('note')),
        );

        return $this->backWithSuccess("Room {$task->room->number} sent back to {$task->housekeeper->name}.");
    }

    private function expectedStatus(Request $request): string
    {
        return $request->validate([
            'expected_status' => ['required', Rule::enum(RoomStatus::class)],
        ])['expected_status'];
    }

    /**
     * The housekeeper the room goes back to.
     *
     * @return Collection<int, User>
     */
    private function sentBackRecipients(CleaningTask $task): Collection
    {
        return collect([$task->housekeeper]);
    }
}
