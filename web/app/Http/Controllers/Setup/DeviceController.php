<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Room;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DeviceController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manageSetup', Room::class);

        return Inertia::render('setup/devices', [
            'devices' => Device::query()->orderBy('name')->get()->map(fn (Device $device) => [
                'id' => $device->id,
                'name' => $device->name,
                'status' => match (true) {
                    $device->blocked_at !== null => 'blocked',
                    $device->token_hash !== null => 'active',
                    default => 'waiting',
                },
                'last_seen_at' => $device->last_seen_at,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manageSetup', Room::class);

        $validated = $request->validate(['name' => ['required', 'string', 'max:100', 'unique:devices,name']]);

        $device = (new Device)->forceFill(['name' => $validated['name'], 'created_by' => $request->user()->id]);
        $device->save();

        return $this->backWithCode($device, "{$device->name} added.");
    }

    public function code(Device $device): RedirectResponse
    {
        Gate::authorize('manageSetup', Room::class);

        return $this->backWithCode($device, "New setup code made for {$device->name}.");
    }

    public function block(Device $device): RedirectResponse
    {
        Gate::authorize('manageSetup', Room::class);

        $device->block();

        return $this->backWithSuccess("{$device->name} blocked.");
    }

    /**
     * The code is shown once: only its hash is stored.
     */
    private function backWithCode(Device $device, string $message): RedirectResponse
    {
        Inertia::flash('deviceCode', [
            'name' => $device->name,
            'code' => $device->issueSetupCode(),
            'minutes' => Device::CODE_MINUTES,
        ]);

        return $this->backWithSuccess($message);
    }
}
