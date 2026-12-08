<?php

namespace App\Http\Controllers;

use App\Actions\Requests\CompleteStaffRequest;
use App\Actions\Requests\ConfirmStaffRequest;
use App\Actions\Requests\SendStaffRequest;
use App\Actions\Rooms\AssignmentRules;
use App\Enums\RequestSide;
use App\Enums\Role;
use App\Enums\StaffRequestStatus;
use App\Http\Requests\Requests\StoreStaffRequestRequest;
use App\Models\Room;
use App\Models\StaffRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Two-way requests between Front Office and housekeeping supervisors.
 */
class StaffRequestController extends Controller
{
    public function index(Request $request, AssignmentRules $rules): Response
    {
        Gate::authorize('viewAny', StaffRequest::class);

        $user = $request->user();
        $filters = $request->validate([
            'tab' => ['nullable', Rule::in(['received', 'sent'])],
            'status' => ['nullable', Rule::enum(StaffRequestStatus::class)],
        ]);
        $tab = $filters['tab'] ?? 'received';

        $requests = StaffRequest::query()
            ->with(['sender:id,name', 'onBehalfOf:id,name', 'recipient:id,name', 'room:id,number', 'confirmer:id,name', 'completer:id,name'])
            ->when(
                $tab === 'sent',
                fn (Builder $query) => $query->where('from_user_id', $user->id),
                fn (Builder $query) => $query->where('from_user_id', '!=', $user->id)->where(
                    fn (Builder $query) => $query
                        ->where('to_user_id', $user->id)
                        ->orWhere(fn (Builder $query) => $query
                            ->whereNull('to_user_id')
                            ->whereIn('to_side', collect(RequestSide::cases())
                                ->filter(fn (RequestSide $side) => in_array($user->role, $side->receiverRoles(), true))
                                ->map->value
                                ->all())),
                ),
            )
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->latest()
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (StaffRequest $item) => [
                'id' => $item->id,
                'from' => $item->sender->name,
                'on_behalf_of' => $item->onBehalfOf?->name,
                'to_side' => $item->to_side->value,
                'to_user' => $item->recipient?->name,
                'room' => $item->room?->number,
                'message' => $item->message,
                'reply' => $item->reply,
                'status' => $item->status->value,
                'created_at' => $item->created_at->toIso8601String(),
                'confirmed_by' => $item->confirmer?->name,
                'confirmed_at' => $item->confirmed_at?->toIso8601String(),
                'done_by' => $item->completer?->name,
                'done_at' => $item->done_at?->toIso8601String(),
                'can_confirm' => $user->can('confirm', $item),
                'can_complete' => $user->can('complete', $item),
            ]);

        return Inertia::render('requests/index', [
            'requests' => $requests,
            'filters' => ['tab' => $tab, 'status' => $filters['status'] ?? ''],
            'rooms' => Room::query()->get(['id', 'number'])->sortBy('number', SORT_NATURAL)->values()
                ->map(fn (Room $room) => ['id' => $room->id, 'number' => $room->number])
                ->values(),
            'people' => User::query()
                ->whereIn('role', [Role::FrontOffice, Role::Supervisor, Role::Housekeeper])
                ->where('is_active', true)
                ->whereKeyNot($user->id)
                ->orderBy('name')
                ->get()
                ->map(fn (User $person) => [
                    'id' => $person->id,
                    'name' => $person->isHousekeeper() ? "{$person->name} (housekeeper, in the app)" : $person->name,
                    'side' => $person->isFrontOffice() ? 'front_office' : 'housekeeping',
                ])
                ->values(),
            'housekeepers' => $user->isSupervisor()
                ? User::query()->where('role', Role::Housekeeper)->where('is_active', true)->orderBy('name')->get()
                    ->filter(fn (User $housekeeper) => $rules->covers($user, $housekeeper))
                    ->map(fn (User $housekeeper) => ['id' => $housekeeper->id, 'name' => $housekeeper->name])
                    ->values()
                : [],
        ]);
    }

    public function store(StoreStaffRequestRequest $request, SendStaffRequest $send): RedirectResponse
    {
        $send->handle(
            $request->user(),
            $request->side(),
            $request->validated('message'),
            $request->room(),
            $request->toUser(),
            $request->onBehalfOf(),
        );

        return $this->backWithSuccess("Request sent to {$request->side()->label()}.");
    }

    public function confirm(Request $request, StaffRequest $staffRequest, ConfirmStaffRequest $confirm): RedirectResponse
    {
        Gate::authorize('confirm', $staffRequest);

        $validated = $request->validate(['reply' => ['nullable', 'string', 'max:500']]);

        $confirm->handle($staffRequest, $request->user(), $validated['reply'] ?? null);

        return $this->backWithSuccess('Request confirmed.');
    }

    public function decline(Request $request, StaffRequest $staffRequest, ConfirmStaffRequest $confirm): RedirectResponse
    {
        Gate::authorize('confirm', $staffRequest);

        $validated = $request->validate(['reply' => ['required', 'string', 'max:500']], ['reply.required' => 'Say why the request is declined.']);

        $confirm->handle($staffRequest, $request->user(), $validated['reply'], decline: true);

        return $this->backWithSuccess('Request declined.');
    }

    public function complete(Request $request, StaffRequest $staffRequest, CompleteStaffRequest $complete): RedirectResponse
    {
        Gate::authorize('complete', $staffRequest);

        $complete->handle($staffRequest, $request->user());

        return $this->backWithSuccess('Request completed.');
    }
}
