<?php

namespace App\Http\Controllers\Api;

use App\Actions\Requests\DutyRouter;
use App\Actions\Rooms\RoomWorkflow;
use App\Enums\CleaningTaskStatus;
use App\Http\Controllers\Controller;
use App\Models\CleaningPhoto;
use App\Models\CleaningTask;
use App\Models\LocationPing;
use App\Models\Room;
use App\Models\User;
use App\Notifications\RoomReadyForInspection;
use App\Support\PhotoAreas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Cleaning in the mobile app: the housekeeper scans the room's fixed QR code, takes before photos, sets an ETA,
 * starts, takes after photos and scans the same room again to finish. Only rooms assigned to them are accepted.
 */
class CleaningController extends Controller
{
    public function __construct(private RoomWorkflow $workflow, private DutyRouter $router) {}

    /**
     * The housekeeper's open rooms: urgent first, then by room number.
     */
    public function index(Request $request): JsonResponse
    {
        $tasks = $this->openTasks($request->user())
            ->sortBy([
                fn (CleaningTask $a, CleaningTask $b) => $b->room->is_urgent <=> $a->room->is_urgent,
                fn (CleaningTask $a, CleaningTask $b) => strnatcmp($a->room->number, $b->room->number),
            ])
            ->map(fn (CleaningTask $task) => $this->present($task))
            ->values();

        return response()->json(['tasks' => $tasks]);
    }

    /**
     * Checks a scanned QR code against the housekeeper's assigned rooms. Changes nothing.
     */
    public function scan(Request $request): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:100']]);

        if ($room = Room::findByQr($request->string('code')->toString())) {
            $this->ping($request, 'scan', $room);
        }

        return response()->json(['task' => $this->present($this->taskForScan($request))]);
    }

    public function photo(Request $request, CleaningTask $task): JsonResponse
    {
        $task = $this->ownTask($request, $task);
        $validated = $request->validate([
            'kind' => ['required', 'in:'.CleaningPhoto::BEFORE.','.CleaningPhoto::AFTER],
            // Optional, because app v0.2.0 sends no area.
            'area' => ['nullable', 'string', 'max:'.PhotoAreas::MAX_LENGTH],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $kind = $validated['kind'];

        $allowed = $kind === CleaningPhoto::BEFORE ? CleaningTaskStatus::Assigned : CleaningTaskStatus::Cleaning;
        if ($task->status !== $allowed) {
            throw ValidationException::withMessages(['photo' => $kind === CleaningPhoto::BEFORE
                ? 'Before photos are taken before you start cleaning.'
                : 'After photos are taken while you are cleaning.']);
        }

        if ($task->roundPhotoCount($kind) >= CleaningPhoto::MAX_PER_KIND) {
            throw ValidationException::withMessages(['photo' => 'You already have '.CleaningPhoto::MAX_PER_KIND." {$kind} photos."]);
        }

        $photo = new CleaningPhoto;
        $photo->forceFill([
            'cleaning_task_id' => $task->id,
            'kind' => $kind,
            'area' => isset($validated['area']) ? trim($validated['area']) : null,
            'path' => $request->file('photo')->store("cleaning/{$task->id}", 'local'),
            'taken_by' => $request->user()->id,
        ])->save();

        $this->ping($request, 'photo', $task->room);

        return response()->json(['message' => 'Photo saved.', 'task' => $this->present($task)]);
    }

    public function start(Request $request, CleaningTask $task): JsonResponse
    {
        $task = $this->ownTask($request, $task);
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:100'],
            'eta_minutes' => ['required', 'integer', 'min:5', 'max:480'],
        ]);
        $this->ensureScanned($request, $task);
        $this->ensureTimedIn($request->user());

        $busy = $this->openTasks($request->user())->first(fn (CleaningTask $open) => $open->status === CleaningTaskStatus::Cleaning);
        if ($busy !== null) {
            throw ValidationException::withMessages(['room' => "Finish Room {$busy->room->number} first."]);
        }

        if ($task->roundPhotoCount(CleaningPhoto::BEFORE) === 0) {
            throw ValidationException::withMessages(['photo' => 'Take at least one before photo first.']);
        }

        $task = $this->workflow->start($task, now()->addMinutes((int) $validated['eta_minutes']), $request->user());
        $this->ping($request, 'start', $task->room);

        return response()->json(['message' => "Cleaning started in Room {$task->room->number}.", 'task' => $this->present($task)]);
    }

    public function finish(Request $request, CleaningTask $task): JsonResponse
    {
        $task = $this->ownTask($request, $task);
        $request->validate(['code' => ['required', 'string', 'max:100']]);
        $this->ensureScanned($request, $task);

        if ($task->status === CleaningTaskStatus::Cleaning && $task->roundPhotoCount(CleaningPhoto::AFTER) === 0) {
            throw ValidationException::withMessages(['photo' => 'Take at least one after photo first.']);
        }

        $task = $this->workflow->finish($task, $request->user());
        $this->ping($request, 'finish', $task->room);

        Notification::send(
            $this->router->inspectionRecipients($request->user()),
            new RoomReadyForInspection($task->room, $request->user()->name),
        );

        return response()->json(['message' => "Room {$task->room->number} is done. It is waiting for inspection.", 'task' => $this->present($task)]);
    }

    /**
     * "Need more time": moves the ETA later, so Front Office can give the guest a true answer.
     */
    public function extend(Request $request, CleaningTask $task): JsonResponse
    {
        $task = $this->ownTask($request, $task);
        $validated = $request->validate(['minutes' => ['required', 'integer', 'in:10,15,30,45,60']]);

        if ($task->status !== CleaningTaskStatus::Cleaning) {
            throw ValidationException::withMessages(['eta' => 'You can only add time while cleaning.']);
        }

        // Add to the promised time, or to now when it has already passed.
        $base = $task->eta_at !== null && $task->eta_at->isFuture() ? $task->eta_at->copy() : now();
        $task = $this->workflow->updateEta($task, $base->addMinutes((int) $validated['minutes']), $request->user());

        return response()->json([
            'message' => "New finish time for Room {$task->room->number}: {$task->eta_at->format('g:i A')}.",
            'task' => $this->present($task),
        ]);
    }

    /**
     * Do Not Disturb or the guest refused service. Stay-over rooms only; no photos needed.
     */
    public function refuse(Request $request, CleaningTask $task): JsonResponse
    {
        $task = $this->ownTask($request, $task);

        $task = $this->workflow->refuse($task, $request->user());
        $this->ping($request, 'refuse', $task->room);

        return response()->json(['message' => "Room {$task->room->number} marked as Do Not Disturb / refused.", 'task' => $this->present($task)]);
    }

    /**
     * @return Collection<int, CleaningTask>
     */
    private function openTasks(User $user)
    {
        return CleaningTask::query()
            ->open()
            ->where('housekeeper_id', $user->id)
            ->with('room.floor:id,name')
            ->get();
    }

    /** A check-in for the Where is everyone page. */
    private function ping(Request $request, string $action, ?Room $room): void
    {
        LocationPing::record($request->user(), $action, $room, $request->attributes->get('device'));
    }

    private function ownTask(Request $request, CleaningTask $task): CleaningTask
    {
        abort_unless($task->housekeeper_id === $request->user()->id, 404);

        return $task->load('room.floor:id,name');
    }

    /**
     * The open task for the scanned room, or a clear message when the code is not one of this housekeeper's rooms.
     */
    private function taskForScan(Request $request): CleaningTask
    {
        $room = Room::findByQr($request->string('code')->toString());
        $tasks = $this->openTasks($request->user());

        if ($room === null) {
            throw ValidationException::withMessages(['code' => "This isn't a room QR code."]);
        }

        $task = $tasks->first(fn (CleaningTask $open) => $open->room_id === $room->id);
        if ($task === null) {
            $assigned = $tasks->map(fn (CleaningTask $open) => $open->room->number)->sort(SORT_NATURAL)->implode(', ');

            throw ValidationException::withMessages(['code' => $assigned === ''
                ? "This is Room {$room->number}. You have no rooms assigned."
                : "This is Room {$room->number}. You're assigned to Room {$assigned}."]);
        }

        return $task;
    }

    private function ensureScanned(Request $request, CleaningTask $task): void
    {
        $room = Room::findByQr($request->string('code')->toString());

        if ($room === null) {
            throw ValidationException::withMessages(['code' => "This isn't a room QR code."]);
        }

        if ($room->id !== $task->room_id) {
            throw ValidationException::withMessages(['code' => "This is Room {$room->number}. Scan Room {$task->room->number}."]);
        }
    }

    private function ensureTimedIn(User $user): void
    {
        if (! $user->currentShift()->exists()) {
            throw ValidationException::withMessages(['shift' => 'Time in first.']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function present(CleaningTask $task): array
    {
        $room = $task->room;
        $photos = $task->photos()->where('created_at', '>=', $task->roundStartedAt())->orderBy('id')->get(['kind', 'area']);
        $before = $photos->where('kind', CleaningPhoto::BEFORE);
        $after = $photos->where('kind', CleaningPhoto::AFTER);

        return [
            'id' => $task->id,
            'room' => [
                'id' => $room->id,
                'number' => $room->number,
                'floor' => $room->floor?->name,
                'is_urgent' => $room->is_urgent,
                'urgent_note' => $room->urgent_note,
                'urgent_until' => $room->urgent_until?->toIso8601String(),
            ],
            'type' => $task->type->value,
            'type_label' => $task->type->label(),
            'status' => $task->status->value,
            'status_label' => $task->status->label(),
            'eta_at' => $task->eta_at?->toIso8601String(),
            'started_at' => $task->started_at?->toIso8601String(),
            'send_back_note' => $task->status === CleaningTaskStatus::Assigned ? $task->send_back_note : null,
            'photos' => [
                'before' => $before->count(),
                'after' => $after->count(),
                'max' => CleaningPhoto::MAX_PER_KIND,
                // Areas already photographed this round, so the app can tick them off.
                'before_areas' => $before->pluck('area')->filter()->values(),
                'after_areas' => $after->pluck('area')->filter()->values(),
            ],
            // Suggested areas for this room: after photos suggest the areas taken before, first.
            'areas' => PhotoAreas::forRoom($room),
        ];
    }
}
