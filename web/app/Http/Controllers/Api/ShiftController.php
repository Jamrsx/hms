<?php

namespace App\Http\Controllers\Api;

use App\Actions\Shifts\ShiftManager;
use App\Http\Controllers\Controller;
use App\Models\LocationPing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftController extends Controller
{
    public function timeIn(Request $request, ShiftManager $shifts): JsonResponse
    {
        $user = $request->user();
        $shift = $shifts->timeIn($user, $user, $request->attributes->get('device'));
        LocationPing::record($user, 'time_in', null, $request->attributes->get('device'));

        return response()->json(['message' => 'You are timed in.', 'timed_in_at' => $shift->timed_in_at]);
    }

    /**
     * Timing out also logs out, so the next person can use the device.
     */
    public function timeOut(Request $request, ShiftManager $shifts): JsonResponse
    {
        $user = $request->user();
        $shift = $shifts->timeOut($user, $user, $request->attributes->get('device'));
        LocationPing::record($user, 'time_out', null, $request->attributes->get('device'));
        $user->currentAccessToken()->delete();

        return response()->json(['message' => 'You are timed out.', 'timed_out_at' => $shift->timed_out_at]);
    }
}
