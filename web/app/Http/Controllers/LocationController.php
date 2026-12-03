<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Floor;
use App\Models\LocationPing;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where is everyone: each housekeeper's last check-in (a room QR scan or an app step) on a floor map,
 * and today's trail for one person. Room-based, because GPS can't tell rooms or floors apart indoors.
 */
class LocationController extends Controller
{
    /** After this long without a check-in, a housekeeper shows as "not seen lately". */
    public const STALE_MINUTES = 30;

    public function index(Request $request): Response
    {
        $validated = $request->validate(['person' => ['nullable', 'integer']]);
        $user = $request->user();

        $people = User::query()
            ->where('role', Role::Housekeeper)
            ->where('is_active', true)
            ->whereHas('currentShift')
            ->when($user->isSupervisor(), fn ($query) => $query->where('supervisor_id', $user->id))
            ->orderBy('name')
            ->get(['id', 'name']);

        $last = LocationPing::query()
            ->whereIn('user_id', $people->pluck('id'))
            ->where('created_at', '>=', now()->startOfDay())
            ->orderByDesc('id')
            ->get()
            ->unique('user_id')
            ->keyBy('user_id');

        $personId = isset($validated['person']) && $people->contains('id', (int) $validated['person'])
            ? (int) $validated['person']
            : $people->first()?->id;

        return Inertia::render('locations/index', [
            'floors' => fn () => Floor::query()
                ->with(['rooms:id,floor_id,number,status'])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get()
                ->map(fn (Floor $floor) => [
                    'id' => $floor->id,
                    'name' => $floor->name,
                    'rooms' => $floor->rooms
                        ->sortBy('number', SORT_NATURAL)
                        ->map(fn (Room $room) => ['id' => $room->id, 'number' => $room->number, 'status' => $room->status->value])
                        ->values(),
                ])
                ->values(),
            'people' => fn () => $people->map(fn (User $person) => [
                'id' => $person->id,
                'name' => $person->name,
                'roomId' => $last->get($person->id)?->room_id,
                'action' => isset($last[$person->id]) ? (LocationPing::LABELS[$last[$person->id]->action] ?? $last[$person->id]->action) : null,
                'at' => $last->get($person->id)?->created_at->toIso8601String(),
                'stale' => ! isset($last[$person->id]) || $last[$person->id]->created_at->lt(now()->subMinutes(self::STALE_MINUTES)),
            ])->values(),
            'personId' => $personId,
            'trail' => fn () => $personId === null ? [] : LocationPing::query()
                ->with('room:id,number')
                ->where('user_id', $personId)
                ->where('created_at', '>=', now()->startOfDay())
                ->orderBy('id')
                ->get()
                ->map(fn (LocationPing $ping) => [
                    'id' => $ping->id,
                    'room' => $ping->room?->number,
                    'action' => LocationPing::LABELS[$ping->action] ?? $ping->action,
                    'at' => $ping->created_at->toIso8601String(),
                ])
                ->values(),
            'staleMinutes' => self::STALE_MINUTES,
        ]);
    }
}
