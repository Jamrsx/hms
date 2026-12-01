<?php

namespace App\Http\Controllers\Api;

use App\Actions\Staff\ChangeTemporaryPassword;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\HotelSetting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', Str::lower($validated['email']))->first();

        if ($user === null || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'Email or password is incorrect. Try again, or ask your supervisor to reset it.',
            ]);
        }

        if (! $user->is_active || ! $user->isHousekeeper()) {
            throw ValidationException::withMessages(['email' => "This account can't log in to the mobile app."]);
        }

        $device = $this->device($request);

        // One person per device, and one device per person.
        $token = DB::transaction(function () use ($user, $device) {
            $device->signOutEveryone();
            $user->tokens()->delete();

            return $user->createToken($device->tokenName(), ['*'], now()->addDay())->plainTextToken;
        });

        return response()->json(['token' => $token, ...$this->profile($user, $device)]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->profile($request->user(), $this->device($request)));
    }

    public function changePassword(Request $request, ChangeTemporaryPassword $change): JsonResponse
    {
        abort_unless($request->user()->must_change_password, 403, 'Your password has already been changed.');

        $validated = $request->validate([
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ]);

        $change->handle($request->user(), $validated['password']);

        return response()->json([
            'message' => 'Password changed.',
            ...$this->profile($request->user(), $this->device($request)),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    private function device(Request $request): Device
    {
        return $request->attributes->get('device');
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(User $user, Device $device): array
    {
        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'must_change_password' => $user->must_change_password,
            ],
            'timed_in_at' => $user->currentShift()->first()?->timed_in_at,
            'device_name' => $device->name,
            'hotel' => [
                'name' => HotelSetting::query()->value('name') ?: config('hms.hotel_name'),
                'timezone' => config('app.timezone'),
            ],
        ];
    }
}
