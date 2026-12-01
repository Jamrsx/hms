<?php

namespace App\Http\Middleware;

use App\Models\Device;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMobileUser
{
    /**
     * Active housekeepers only, on the device they logged in on. A temporary password must be changed first.
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Device $device */
        $device = $request->attributes->get('device');
        $user = $request->user();
        $token = $user->currentAccessToken();

        if (! $user->is_active || ! $user->isHousekeeper() || $token->name !== $device->tokenName()) {
            $token->delete();

            return response()->json(['code' => 'signed_out', 'message' => 'Please log in again.'], 401);
        }

        if ($user->must_change_password && ! $request->routeIs('api.me', 'api.password', 'api.logout')) {
            return response()->json([
                'code' => 'password_change_required',
                'message' => 'Change your temporary password first.',
            ], 403);
        }

        return $next($request);
    }
}
