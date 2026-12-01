<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Http\Requests\Setup\StoreRoomRequest;
use App\Http\Requests\Setup\UpdateRoomRequest;
use App\Models\Category;
use App\Models\Floor;
use App\Models\Room;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RoomController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manageSetup', Room::class);

        return Inertia::render('setup/rooms', [
            'rooms' => Room::query()
                ->with(['floor:id,name', 'category:id,name'])
                ->orderBy('number')
                ->get()
                ->map(fn (Room $room) => [
                    'id' => $room->id,
                    'number' => $room->number,
                    'floor_id' => $room->floor_id,
                    'category_id' => $room->category_id,
                    'notes' => $room->notes,
                    'status' => $room->status->value,
                    'status_label' => $room->status->label(),
                    'floor' => $room->floor->name,
                    'category' => $room->category?->name,
                ]),
            'floors' => Floor::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreRoomRequest $request): RedirectResponse
    {
        $room = Room::create($request->validated());

        return $this->backWithSuccess("Room {$room->number} added.");
    }

    public function update(UpdateRoomRequest $request, Room $room): RedirectResponse
    {
        $room->update($request->validated());

        return $this->backWithSuccess("Room {$room->number} updated.");
    }

    public function destroy(Room $room): RedirectResponse
    {
        Gate::authorize('manageSetup', Room::class);

        if ($room->statusRecords()->exists()) {
            return back()->withErrors([
                'number' => "Room {$room->number} has history; set it Out of order instead.",
            ]);
        }

        $room->delete();

        return $this->backWithSuccess("Room {$room->number} deleted.");
    }
}
