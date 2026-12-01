<?php

namespace App\Http\Controllers;

use App\Actions\Staff\CreateStaffAccount;
use App\Actions\Staff\DeactivateStaffAccount;
use App\Actions\Staff\ResetStaffPassword;
use App\Enums\Role;
use App\Http\Requests\Staff\MoveHousekeepersRequest;
use App\Http\Requests\Staff\ResetStaffPasswordRequest;
use App\Http\Requests\Staff\StoreStaffRequest;
use App\Http\Requests\Staff\UpdateStaffRequest;
use App\Models\User;
use App\Support\HousekeeperHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class StaffController extends Controller
{
    private const COLUMNS = ['id', 'name', 'email', 'role', 'supervisor_id', 'is_active', 'must_change_password', 'deactivated_at'];

    public function index(Request $request, HousekeeperHistory $history): Response
    {
        $actor = $request->user();
        Gate::authorize('viewStaff', User::class);

        if ($actor->isSupervisor()) {
            $staff = $actor->housekeepers()->orderBy('name')->get(self::COLUMNS);

            return Inertia::render('staff/index', [
                'staff' => $staff,
                'housekeepers' => [],
                'supervisors' => [],
                'history' => $history->for($staff->pluck('id')),
            ]);
        }

        return Inertia::render('staff/index', [
            'history' => [],
            'staff' => User::query()
                ->whereIn('role', [Role::FrontOffice, Role::Supervisor])
                ->orderBy('role')->orderBy('name')
                ->get(self::COLUMNS),
            'housekeepers' => User::query()
                ->where('role', Role::Housekeeper)
                ->with('supervisor:id,name,is_active')
                ->orderBy('name')
                ->get(self::COLUMNS),
            'supervisors' => User::query()
                ->where('role', Role::Supervisor)->where('is_active', true)
                ->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreStaffRequest $request, CreateStaffAccount $create): RedirectResponse
    {
        $create->handle($request->user(), [
            'name' => $request->string('name')->toString(),
            'email' => $request->string('email')->toString(),
            'password' => $request->string('password')->toString(),
            'role' => Role::tryFrom((string) $request->input('role')) ?? Role::Housekeeper,
        ]);

        return $this->backWithSuccess("Account created for {$request->string('name')}.");
    }

    public function update(UpdateStaffRequest $request, User $user): RedirectResponse
    {
        $user->update($request->validated());

        return $this->backWithSuccess("Account updated for {$user->name}.");
    }

    public function deactivate(Request $request, User $user, DeactivateStaffAccount $deactivate): RedirectResponse
    {
        Gate::authorize('deactivate', $user);

        $deactivate->handle($request->user(), $user);

        return $this->backWithSuccess("Account deactivated for {$user->name}.");
    }

    public function reactivate(User $user): RedirectResponse
    {
        Gate::authorize('reactivate', $user);

        $user->forceFill(['is_active' => true, 'deactivated_at' => null])->save();

        return $this->backWithSuccess("Account reactivated for {$user->name}.");
    }

    public function resetPassword(ResetStaffPasswordRequest $request, User $user, ResetStaffPassword $reset): RedirectResponse
    {
        $reset->handle($request->user(), $user, $request->validated('password'));

        return $this->backWithSuccess("Password reset for {$user->name}.");
    }

    public function move(MoveHousekeepersRequest $request): RedirectResponse
    {
        $supervisor = User::query()->findOrFail($request->integer('supervisor_id'));
        $moved = User::query()
            ->where('role', Role::Housekeeper)
            ->whereIn('id', $request->validated('housekeeper_ids'))
            ->update(['supervisor_id' => $supervisor->id]);

        return $this->backWithSuccess($moved.' '.Str::plural('housekeeper', $moved)." moved to {$supervisor->name}.");
    }
}
