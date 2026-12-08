<?php

namespace App\Http\Controllers;

use App\Actions\Requests\DutyRouter;
use App\Actions\Rooms\RoomWorkflow;
use App\Enums\RoomStatus;
use App\Http\Controllers\Concerns\EnsuresRoomIsCurrent;
use App\Http\Requests\Rooms\AssignRoomsRequest;
use App\Models\Room;
use App\Models\User;
use App\Notifications\RoomUrgent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

/**
 * Room-level actions: occupancy, urgent, Out of order and assigning rooms to housekeepers.
 */
class RoomActionController extends Controller
{
    use EnsuresRoomIsCurrent;

    public function __construct(private RoomWorkflow $workflow, private DutyRouter $router) {}

    public function occupied(Request $request, Room $room): RedirectResponse
    {
        Gate::authorize('markOccupied', Room::class);
        $this->ensureCurrent($room, $this->expectedStatus($request));

        $this->workflow->markOccupied($room, $request->user());

        return $this->backWithSuccess("Room {$room->number} is now Occupied.");
    }

    public function checkedOut(Request $request, Room $room): RedirectResponse
    {
        Gate::authorize('checkOut', Room::class);
        $this->ensureCurrent($room, $this->expectedStatus($request));

        $room = $this->workflow->checkOut($room, $request->user());

        // The floor's housekeeper gets the room straight away; Front Office can still reassign it.
        $housekeeper = $room->floor()->first()?->housekeeper;

        if ($housekeeper !== null && $housekeeper->is_active) {
            $this->workflow->assign($room, $housekeeper, $request->user());

            return $this->backWithSuccess("Room {$room->number} checked out and assigned to {$housekeeper->name}.");
        }

        return $this->backWithSuccess("Room {$room->number} checked out. It is now Dirty.");
    }

    public function urgent(Request $request, Room $room): RedirectResponse
    {
        Gate::authorize('setUrgent', Room::class);
        $validated = $request->validate([
            'expected_status' => ['required', Rule::enum(RoomStatus::class)],
            'urgent' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:200'],
            'needed_in' => ['nullable', 'integer', 'in:15,30,45,60,90,120'],
        ]);
        $this->ensureCurrent($room, $validated['expected_status']);

        if (! $request->boolean('urgent')) {
            $this->workflow->clearUrgent($room, $request->user());

            return $this->backWithSuccess("Room {$room->number} is no longer urgent.");
        }

        $wasUrgent = $room->is_urgent;
        $room = $this->workflow->raiseUrgent(
            $room,
            $request->user(),
            filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            isset($validated['needed_in']) ? now()->addMinutes((int) $validated['needed_in']) : null,
        );

        if (! $wasUrgent) {
            Notification::send($this->urgentRecipients($room), new RoomUrgent($room, $request->user()->name));
        }

        return $this->backWithSuccess("Room {$room->number} marked urgent.");
    }

    public function setOutOfOrder(Request $request, Room $room): RedirectResponse
    {
        Gate::authorize('setOutOfOrder', Room::class);
        $validated = $request->validate([
            'expected_status' => ['required', Rule::enum(RoomStatus::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->ensureCurrent($room, $validated['expected_status']);

        $this->workflow->setOutOfOrder($room, $request->user(), $validated['note'] ?? null);

        return $this->backWithSuccess("Room {$room->number} is now Out of order.");
    }

    public function clearOutOfOrder(Request $request, Room $room): RedirectResponse
    {
        Gate::authorize('clearOutOfOrder', Room::class);
        $validated = $request->validate([
            'expected_status' => ['required', Rule::enum(RoomStatus::class)],
            'to' => ['required', Rule::in([RoomStatus::Dirty->value, RoomStatus::Ready->value])],
        ]);
        $this->ensureCurrent($room, $validated['expected_status']);

        $this->workflow->clearOutOfOrder($room, $request->user(), RoomStatus::from($validated['to']));

        return $this->backWithSuccess("Room {$room->number} is back in service as ".RoomStatus::from($validated['to'])->label().'.');
    }

    /**
     * Assigns every given room to the housekeeper, or none of them if any room cannot be assigned.
     */
    public function assign(AssignRoomsRequest $request): RedirectResponse
    {
        $housekeeper = $request->housekeeper();
        $expected = $request->validated('expected_status');
        $rooms = Room::query()->whereKey($request->validated('room_ids'))->orderBy('id')->get();

        DB::transaction(function () use ($rooms, $expected, $housekeeper, $request) {
            foreach ($rooms as $room) {
                $this->ensureCurrent($room, $expected[$room->id]);
                $this->workflow->assign($room, $housekeeper, $request->user(), $request->taskType());
            }
        });

        return $this->backWithSuccess(($rooms->count() === 1 ? "Room {$rooms->sole()->number}" : "{$rooms->count()} rooms")." assigned to {$housekeeper->name}.");
    }

    public function unassign(Request $request, Room $room): RedirectResponse
    {
        Gate::authorize('unassign', Room::class);
        $validated = $request->validate([
            'expected_status' => ['required', Rule::enum(RoomStatus::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->ensureCurrent($room, $validated['expected_status']);

        $this->workflow->unassign($room, $request->user(), $validated['note'] ?? null);

        return $this->backWithSuccess("Room {$room->number} unassigned.");
    }

    private function expectedStatus(Request $request): string
    {
        return $request->validate([
            'expected_status' => ['required', Rule::enum(RoomStatus::class)],
        ])['expected_status'];
    }

    /**
     * The open task's housekeeper (if any) plus whoever is on duty for housekeeping, without duplicates.
     *
     * @return Collection<int, User>
     */
    private function urgentRecipients(Room $room): Collection
    {
        $housekeeper = $room->openTask()->with('housekeeper')->first()?->housekeeper;

        return collect([$housekeeper])
            ->merge($this->router->housekeepingRecipients())
            ->filter(fn (?User $user) => $user !== null && $user->is_active)
            ->unique('id')
            ->values();
    }
}
