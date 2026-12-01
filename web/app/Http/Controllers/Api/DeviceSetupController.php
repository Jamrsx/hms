<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\HotelSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DeviceSetupController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        // The website shows the code as "1234 5678", so it works with or without the space.
        $request->merge(['code' => preg_replace('/\s+/', '', $request->string('code')->toString())]);

        $validated = $request->validate(['code' => ['required', 'string', 'digits:8']]);
        $activated = Device::activate($validated['code']);

        if ($activated === null) {
            throw ValidationException::withMessages([
                'code' => 'This setup code is wrong or has expired. Ask Front Office for a new one.',
            ]);
        }

        [$device, $token] = $activated;

        return response()->json([
            'device_token' => $token,
            'device_name' => $device->name,
            'hotel_name' => HotelSetting::query()->value('name') ?: config('hms.hotel_name'),
        ]);
    }
}
