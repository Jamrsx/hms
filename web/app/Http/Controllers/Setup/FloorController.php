<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Http\Requests\Setup\StoreFloorRequest;
use App\Http\Requests\Setup\UpdateFloorRequest;
use App\Models\Floor;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class FloorController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manageSetup', Room::class);

        return Inertia::render('setup/floors', [
            'floors' => Floor::query()->withCount('rooms')->with('housekeeper:id,name')->orderBy('sort_order')->orderBy('name')->get()
                ->map(fn (Floor $floor) => [
                    'id' => $floor->id,
                    'name' => $floor->name,
                    'sort_order' => $floor->sort_order,
                    'rooms_count' => $floor->rooms_count,
                    'housekeeper_id' => $floor->housekeeper_id,
                    'housekeeper' => $floor->housekeeper?->name,
                ]),
            'housekeepers' => User::query()->where('role', 'housekeeper')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreFloorRequest $request): RedirectResponse
    {
        $floor = Floor::create($request->validated());

        return $this->backWithSuccess("Floor {$floor->name} added.");
    }

    public function update(UpdateFloorRequest $request, Floor $floor): RedirectResponse
    {
        $floor->update($request->validated());

        return $this->backWithSuccess("Floor {$floor->name} updated.");
    }

    public function destroy(Floor $floor): RedirectResponse
    {
        Gate::authorize('manageSetup', Room::class);

        if ($floor->rooms()->exists()) {
            return back()->withErrors(['name' => "{$floor->name} still has rooms; move or remove them first."]);
        }

        $floor->delete();

        return $this->backWithSuccess("Floor {$floor->name} deleted.");
    }
}
