<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Http\Requests\Setup\UpdateHotelSettingRequest;
use App\Models\HotelSetting;
use App\Models\Room;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class HotelSettingController extends Controller
{
    public function edit(): Response
    {
        Gate::authorize('manageSetup', Room::class);

        return Inertia::render('setup/hotel', [
            'setting' => HotelSetting::current()->only(['name', 'address']),
        ]);
    }

    public function update(UpdateHotelSettingRequest $request): RedirectResponse
    {
        HotelSetting::current()->update($request->validated());

        return $this->backWithSuccess('Hotel details updated.');
    }
}
