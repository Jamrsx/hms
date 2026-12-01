<?php

namespace App\Http\Middleware;

use App\Models\Device;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDevice
{
    /**
     * Only approved hotel devices may use the mobile API.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $device = Device::findByToken((string) $request->header('X-Device-Token'));

        if ($device === null) {
            return response()->json([
                'code' => 'device_not_allowed',
                'message' => 'This device is blocked or not set up. Ask Front Office for a setup code.',
            ], 403);
        }

        if ($device->last_seen_at === null || $device->last_seen_at->lt(now()->subMinute())) {
            $device->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        $request->attributes->set('device', $device);

        return $next($request);
    }
}
