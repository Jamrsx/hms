<?php

namespace App\Http\Controllers;

use App\Enums\CleaningTaskStatus;
use App\Enums\ProblemReportStatus;
use App\Enums\Role;
use App\Enums\RoomStatus;
use App\Models\ProblemReport;
use App\Models\Room;
use App\Models\Shift;
use App\Support\RoomCards;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Front Office home: occupancy, how many rooms are ready, urgent requests, open problem reports and who is on duty.
 */
class DashboardController extends Controller
{
    /** Props the dashboard refreshes on every poll. */
    public const PROPS = ['occupancy', 'ready', 'notReady', 'urgentRooms', 'openProblems', 'housekeepersOnShift', 'supervisorsOnDuty'];

    public function __invoke(Request $request): Response|RedirectResponse
    {
        // Fortify sends everyone to /dashboard after login; a supervisor's home is the team board.
        if ($request->user()->isSupervisor()) {
            return redirect()->route('team.index');
        }

        abort_unless($request->user()->isFrontOffice(), 403);

        return Inertia::render('dashboard', [
            'occupancy' => fn () => $this->occupancy(),
            'ready' => fn () => Room::query()->where('status', RoomStatus::Ready)->count(),
            'notReady' => fn () => Room::query()->whereIn('status', [
                RoomStatus::Dirty, RoomStatus::Assigned, RoomStatus::Cleaning, RoomStatus::Inspection,
            ])->count(),
            'urgentRooms' => fn () => RoomCards::withOpenProblem(Room::query()->with(RoomCards::eagerLoads()))
                ->where('is_urgent', true)
                ->get()
                ->sortBy('number', SORT_NATURAL)
                ->map(fn (Room $room) => RoomCards::fromRoom($room))
                ->values()
                ->all(),
            'openProblems' => fn () => ProblemReport::query()
                ->with('room:id,number')
                ->withCount('photos')
                ->where('status', ProblemReportStatus::Open)
                ->latest()
                ->latest('id')
                ->get()
                ->map(fn (ProblemReport $report) => [
                    'id' => $report->id,
                    'roomId' => $report->room->id,
                    'roomNumber' => $report->room->number,
                    'description' => $report->description,
                    'reportedAt' => $report->created_at->toIso8601String(),
                    'photoCount' => $report->photos_count,
                ])
                ->all(),
            'activeRooms' => fn () => $this->activeRooms(),
            'housekeepersOnShift' => fn () => $this->timedIn(Role::Housekeeper),
            'supervisorsOnDuty' => fn () => $this->timedIn(Role::Supervisor),
        ]);
    }

    /**
     * Rooms being cleaned now or waiting for inspection, stay-overs included, inspection first.
     *
     * @return array<int, array<string, mixed>>
     */
    private function activeRooms(): array
    {
        return RoomCards::withOpenProblem(Room::query()->with([...RoomCards::eagerLoads(), 'openTask']))
            ->whereHas('openTask', fn (Builder $task) => $task->whereIn('status', [CleaningTaskStatus::Cleaning, CleaningTaskStatus::Inspection]))
            ->get()
            ->sortBy([
                fn (Room $a, Room $b) => ($a->openTask->status === CleaningTaskStatus::Inspection ? 0 : 1) <=> ($b->openTask->status === CleaningTaskStatus::Inspection ? 0 : 1),
                fn (Room $a, Room $b) => strnatcmp($a->number, $b->number),
            ])
            ->map(fn (Room $room) => RoomCards::fromRoom($room) + ['taskStatus' => $room->openTask->status->value])
            ->values()
            ->all();
    }

    /**
     * Who in the role is timed in now, earliest first.
     *
     * @return array<int, array{id: int, name: string, since: string}>
     */
    private function timedIn(Role $role): array
    {
        return Shift::query()->open()
            ->whereHas('user', fn (Builder $query) => $query->where('role', $role))
            ->with('user:id,name')
            ->oldest('timed_in_at')
            ->get()
            ->map(fn (Shift $shift) => [
                'id' => $shift->id,
                'name' => $shift->user->name,
                'since' => $shift->timed_in_at->toIso8601String(),
            ])
            ->all();
    }

    /**
     * Occupied rooms over every room that can be used, so out of order rooms are left out of the total.
     *
     * @return array{occupied: int, total: int, percent: int}
     */
    private function occupancy(): array
    {
        $total = Room::query()->where('status', '!=', RoomStatus::OutOfOrder)->count();
        $occupied = Room::query()->where('status', RoomStatus::Occupied)->count();

        return [
            'occupied' => $occupied,
            'total' => $total,
            'percent' => $total === 0 ? 0 : intdiv($occupied * 100, $total),
        ];
    }
}
