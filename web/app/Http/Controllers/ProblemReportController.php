<?php

namespace App\Http\Controllers;

use App\Actions\Problems\ResolveProblemReport;
use App\Actions\Problems\SubmitProblemReport;
use App\Actions\Requests\DutyRouter;
use App\Actions\Rooms\AssignmentRules;
use App\Actions\Rooms\RoomWorkflow;
use App\Enums\ProblemReportStatus;
use App\Enums\Role;
use App\Enums\RoomStatus;
use App\Http\Controllers\Concerns\EnsuresRoomIsCurrent;
use App\Http\Requests\Problems\StoreProblemReportRequest;
use App\Models\ProblemReport;
use App\Models\ProblemReportPhoto;
use App\Models\Room;
use App\Models\User;
use App\Notifications\ProblemReported;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Problem reports with photos. Front Office and supervisors file them; only Front Office resolves them.
 */
class ProblemReportController extends Controller
{
    use EnsuresRoomIsCurrent;

    public function index(Request $request, AssignmentRules $rules): Response
    {
        Gate::authorize('viewAny', ProblemReport::class);

        $user = $request->user();
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ProblemReportStatus::class)],
            'room' => ['nullable', 'integer'],
            'mine' => ['nullable', 'boolean'],
            'kind' => ['nullable', Rule::in(array_keys(ProblemReport::KINDS))],
        ]);
        $mine = $user->isSupervisor() && $request->boolean('mine');

        $reports = ProblemReport::query()
            ->with(['room:id,number,status', 'reporter:id,name', 'onBehalfOf:id,name', 'resolver:id,name', 'photos'])
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['room'] ?? null, fn (Builder $query, int $room) => $query->where('room_id', $room))
            ->when($filters['kind'] ?? null, fn (Builder $query, string $kind) => $query->where('kind', $kind))
            ->when($mine, fn (Builder $query) => $query->where(
                fn (Builder $query) => $query
                    ->where('reported_by', $user->id)
                    ->orWhereIn('reported_by', $this->team($user))
                    ->orWhereIn('on_behalf_of_id', $this->team($user)),
            ))
            ->latest()
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (ProblemReport $report) => [
                'id' => $report->id,
                'room' => ['id' => $report->room_id, 'number' => $report->room->number, 'status' => $report->room->status->value],
                'description' => $report->description,
                'kind' => $report->kind,
                'kind_label' => ProblemReport::KINDS[$report->kind] ?? 'Other',
                'status' => $report->status->value,
                'reported_by' => $report->reporter->name,
                'on_behalf_of' => $report->onBehalfOf?->name,
                'created_at' => $report->created_at->toIso8601String(),
                'resolved_by' => $report->resolver?->name,
                'resolved_at' => $report->resolved_at?->toIso8601String(),
                'resolution_note' => $report->resolution_note,
                'photos' => $report->photos->map(fn (ProblemReportPhoto $photo) => [
                    'id' => $photo->id,
                    'url' => $photo->url(),
                    'name' => $photo->original_name,
                ])->values(),
                'can_resolve' => $report->status === ProblemReportStatus::Open && $user->can('resolve', $report),
                'can_set_out_of_order' => $report->status === ProblemReportStatus::Open
                    && $report->room->status !== RoomStatus::OutOfOrder
                    && $user->can('setOutOfOrder', $report),
            ]);

        return Inertia::render('problems/index', [
            'reports' => $reports,
            'filters' => [
                'status' => $filters['status'] ?? '',
                'room' => isset($filters['room']) ? (string) $filters['room'] : '',
                'mine' => $mine,
                'kind' => $filters['kind'] ?? '',
            ],
            'kinds' => collect(ProblemReport::KINDS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
            'rooms' => Room::query()->get(['id', 'number', 'status'])->sortBy('number', SORT_NATURAL)->values()
                ->map(fn (Room $room) => ['id' => $room->id, 'number' => $room->number, 'status' => $room->status->value])
                ->values(),
            'housekeepers' => $user->isSupervisor()
                ? User::query()->where('role', Role::Housekeeper)->where('is_active', true)->orderBy('name')->get()
                    ->filter(fn (User $housekeeper) => $rules->covers($user, $housekeeper))
                    ->map(fn (User $housekeeper) => ['id' => $housekeeper->id, 'name' => $housekeeper->name])
                    ->values()
                : [],
        ]);
    }

    public function store(StoreProblemReportRequest $request, SubmitProblemReport $submit, DutyRouter $router): RedirectResponse
    {
        $room = $request->room();

        $report = $submit->handle(
            $room,
            $request->user(),
            $request->validated('description'),
            $request->file('photos'),
            $request->onBehalfOf(),
            $request->boolean('set_out_of_order'),
            $request->validated('kind') ?? 'damaged',
        );

        $recipients = $router->frontOfficeRecipients()
            ->merge($router->housekeepingRecipients())
            ->unique('id')
            ->reject(fn (User $user) => $user->is($request->user()));

        Notification::send($recipients, new ProblemReported($report, $room));

        return $this->backWithSuccess("Problem reported for room {$room->number}.");
    }

    public function resolve(Request $request, ProblemReport $report, ResolveProblemReport $resolve): RedirectResponse
    {
        Gate::authorize('resolve', $report);
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);

        $resolve->handle($report, $request->user(), $validated['note'] ?? null);

        return $this->backWithSuccess("Problem in room {$report->room->number} resolved.");
    }

    public function outOfOrder(Request $request, ProblemReport $report, RoomWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('setOutOfOrder', $report);
        $validated = $request->validate(['expected_status' => ['required', Rule::enum(RoomStatus::class)]]);
        $room = $report->room;
        $this->ensureCurrent($room, $validated['expected_status']);

        $workflow->setOutOfOrder($room, $request->user(), "Problem report #{$report->id}");

        return $this->backWithSuccess("Room {$room->number} is now Out of order.");
    }

    /**
     * Ids of the supervisor's own housekeepers, as a subquery.
     *
     * @return Builder<User>
     */
    private function team(User $supervisor): Builder
    {
        return User::query()->select('id')->where('supervisor_id', $supervisor->id);
    }
}
