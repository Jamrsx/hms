<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Http\Requests\Setup\StoreFloorRequest;
use App\Http\Requests\Setup\UpdateFloorRequest;
use App\Models\Floor;
use App\Models\Room;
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
            'floors' => Floor::query()->withCount('rooms')->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(StoreFloorRequest $request): RedirectResponse
    {
        Floor::create($request->validated());

        return back();
    }

    public function update(UpdateFloorRequest $request, Floor $floor): RedirectResponse
    {
        $floor->update($request->validated());

        return back();
    }

    public function destroy(Floor $floor): RedirectResponse
    {
        Gate::authorize('manageSetup', Room::class);

        if ($floor->rooms()->exists()) {
            return back()->withErrors(['name' => "{$floor->name} still has rooms; move or remove them first."]);
        }

        $floor->delete();

        return back();
    }
}
