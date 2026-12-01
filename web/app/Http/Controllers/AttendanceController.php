<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();

        $scope = fn (Builder $query) => $actor->isSupervisor()
            ? $query->where(fn ($q) => $q->whereKey($actor->id)->orWhere('supervisor_id', $actor->id))
            : $query->whereIn('role', [Role::Supervisor, Role::Housekeeper]);

        $people = User::query()
            ->where('is_active', true)
            ->tap($scope)
            ->with(['latestShift', 'supervisor:id,name'])
            ->orderBy('role')->orderBy('name')
            ->get();

        $shifts = Shift::query()
            ->whereHas('user', $scope)
            ->with(['user:id,name,role', 'timedInBy:id,name', 'timedOutBy:id,name', 'timedInDevice:id,name', 'timedOutDevice:id,name'])
            ->orderByDesc('timed_in_at')->orderByDesc('id')
            ->paginate(50)
            ->through(fn (Shift $shift) => [
                'id' => $shift->id,
                'user_id' => $shift->user_id,
                'name' => $shift->user->name,
                'role' => $shift->user->role->value,
                'timed_in_at' => $shift->timed_in_at,
                'timed_out_at' => $shift->timed_out_at,
                'timed_in_by_name' => $shift->timedInBy->name,
                'timed_out_by_name' => $shift->timedOutBy?->name,
                'timed_in_device' => $shift->timedInDevice?->name,
                'timed_out_device' => $shift->timedOutDevice?->name,
                'timed_in_by_other' => (int) $shift->timed_in_by !== (int) $shift->user_id,
                'timed_out_by_other' => $shift->timed_out_by !== null && (int) $shift->timed_out_by !== (int) $shift->user_id,
                'entered_by_other' => (int) $shift->timed_in_by !== (int) $shift->user_id
                    || ($shift->timed_out_by !== null && (int) $shift->timed_out_by !== (int) $shift->user_id),
                'is_long' => $shift->isLong(),
            ]);

        return Inertia::render('attendance/index', [
            'rows' => $people->map(function (User $user) use ($actor) {
                $shift = $user->latestShift;

                return [
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'role' => $user->role->value,
                    'supervisor_name' => $user->supervisor?->name,
                    'on_shift' => $shift !== null && $shift->timed_out_at === null,
                    'is_long' => $shift?->isLong() ?? false,
                    'entered_by_other' => $shift !== null && (int) $shift->timed_in_by !== (int) $user->id,
                    'can_manage' => $actor->isSupervisor()
                        && ($user->is($actor) || (int) $user->supervisor_id === (int) $actor->id),
                ];
            })->values(),
            'shifts' => $shifts,
        ]);
    }
}
