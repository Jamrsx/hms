<?php

namespace App\Http\Controllers;

use App\Actions\Rooms\AssignmentRules;
use App\Enums\Role;
use App\Enums\RoomStatus;
use App\Models\Room;
use App\Models\User;
use App\Support\HousekeeperRows;
use App\Support\InspectionQueue;
use App\Support\MakeupToday;
use App\Support\RoomCards;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What every housekeeper on shift is doing now, and the rooms waiting for inspection.
 */
class HousekeepingController extends Controller
{
    /** Props the screen refreshes on every poll. */
    public const PROPS = ['workers', 'inspections', 'unassigned', 'assignableHousekeepers', 'makeup'];

    public function __construct(private AssignmentRules $rules, private HousekeeperRows $rows, private InspectionQueue $queue) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('housekeeping/index', [
            'unassigned' => fn () => RoomCards::withOpenProblem(Room::query()->with(RoomCards::eagerLoads()))
                ->where('status', RoomStatus::Dirty)
                ->get()
                ->sortBy([['is_urgent', 'desc'], fn (Room $a, Room $b) => strnatcmp($a->number, $b->number)])
                ->map(fn (Room $room) => RoomCards::fromRoom($room))
                ->values()
                ->all(),
            'assignableHousekeepers' => fn () => $this->rules->assignableFor($user)
                ->map(fn (User $housekeeper) => ['id' => $housekeeper->id, 'name' => $housekeeper->name])
                ->values(),
            'workers' => fn () => $this->workers(),
            'inspections' => fn () => $this->queue->rooms(),
            'makeup' => fn () => MakeupToday::rows(),
        ]);
    }

    /**
     * Housekeepers on shift, by name.
     *
     * @return array<int, array<string, mixed>>
     */
    private function workers(): array
    {
        $onShift = User::query()
            ->where('role', Role::Housekeeper)
            ->whereHas('currentShift')
            ->with('supervisor:id,name')
            ->get()
            ->sortBy(fn (User $user) => mb_strtolower($user->name));

        return $this->rows->for($onShift);
    }
}
