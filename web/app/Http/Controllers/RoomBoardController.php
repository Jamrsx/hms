<?php

namespace App\Http\Controllers;

use App\Actions\Rooms\AssignmentRules;
use App\Enums\CleaningTaskStatus;
use App\Enums\CleaningTaskType;
use App\Enums\ProblemReportStatus;
use App\Enums\RoomStatus;
use App\Enums\StaffRequestStatus;
use App\Http\Requests\Rooms\AddRoomRequest;
use App\Http\Requests\Rooms\EditRoomRequest;
use App\Models\Category;
use App\Models\CleaningTask;
use App\Models\Floor;
use App\Models\ProblemReport;
use App\Models\ProblemReportPhoto;
use App\Models\Room;
use App\Models\StaffRequest;
use App\Models\StatusRecord;
use App\Models\User;
use App\Support\RoomCards;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The rooms board (key rack) for Front Office and supervisors, with the room panel loaded on demand
 * (`?room=ID`, partial reload of `selectedRoom`).
 */
class RoomBoardController extends Controller
{
    public function __construct(private AssignmentRules $rules) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = $request->validate([
            'floor' => ['nullable', 'integer'],
            'category' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(RoomStatus::class)],
            'mine' => ['nullable', 'boolean'],
            'room' => ['nullable', 'integer'],
        ]);
        $mine = $user->isSupervisor() && $request->boolean('mine');

        return Inertia::render('rooms/index', [
            'floors' => fn () => $this->floors($filters, $mine ? $user : null),
            'counts' => fn () => $this->counts(),
            'urgentCount' => fn () => Room::query()->where('is_urgent', true)->count(),
            'filters' => [
                'floor' => isset($filters['floor']) ? (string) $filters['floor'] : '',
                'category' => isset($filters['category']) ? (string) $filters['category'] : '',
                'status' => $filters['status'] ?? '',
                'mine' => $mine,
            ],
            'options' => fn () => [
                'floors' => Floor::query()->orderByDesc('sort_order')->orderBy('name')->get(['id', 'name'])
                    ->map(fn (Floor $floor) => ['id' => $floor->id, 'name' => $floor->name])->values(),
                'categories' => Category::query()->orderBy('name')->get(['id', 'name'])
                    ->map(fn (Category $category) => ['id' => $category->id, 'name' => $category->name])->values(),
            ],
            'assignableHousekeepers' => fn () => $this->rules->assignableFor($user)
                ->map(fn (User $housekeeper) => ['id' => $housekeeper->id, 'name' => $housekeeper->name])
                ->values(),
            'selectedRoom' => Inertia::optional(fn () => isset($filters['room'])
                ? $this->detail($filters['room'], $user)
                : null),
        ]);
    }

    /**
     * Add a room without leaving the board, along with its floor and category when those are new.
     */
    public function store(AddRoomRequest $request): RedirectResponse
    {
        $category = $request->validated('category');

        $room = DB::transaction(fn () => Room::create([
            'number' => $request->validated('number'),
            'floor_id' => Floor::findOrCreateByName($request->validated('floor'))->id,
            'category_id' => $category === null ? null : Category::findOrCreateByName($category)->id,
        ]));

        return $this->backWithSuccess("Room {$room->number} added.");
    }

    /**
     * Edit a room's details from its panel. Its status is left alone.
     */
    public function update(EditRoomRequest $request, Room $room): RedirectResponse
    {
        $category = $request->validated('category');

        DB::transaction(fn () => $room->update([
            'number' => $request->validated('number'),
            'floor_id' => Floor::findOrCreateByName($request->validated('floor'), $room->floor)->id,
            'category_id' => $category === null ? null : Category::findOrCreateByName($category, $room->category)->id,
            'notes' => $request->validated('notes'),
        ]));

        return $this->backWithSuccess("Room {$room->number} updated.");
    }

    /**
     * Floors top first, each with its rooms in number order. Floors left without rooms by the filters are dropped.
     *
     * @param  array<string, mixed>  $filters
     * @return array<int, array<string, mixed>>
     */
    private function floors(array $filters, ?User $teamOf): array
    {
        $rooms = RoomCards::withOpenProblem(Room::query()->with(RoomCards::eagerLoads()))
            ->when($filters['floor'] ?? null, fn (Builder $query, int $floor) => $query->where('floor_id', $floor))
            ->when($filters['category'] ?? null, fn (Builder $query, int $category) => $query->where('category_id', $category))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($teamOf, fn (Builder $query, User $supervisor) => $query->whereIn(
                'current_housekeeper_id',
                User::query()->select('id')->where('supervisor_id', $supervisor->id),
            ))
            ->get()
            ->sortBy('number', SORT_NATURAL)
            ->groupBy('floor_id');

        return Floor::query()
            ->orderByDesc('sort_order')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->filter(fn (Floor $floor) => $rooms->has($floor->id))
            ->map(fn (Floor $floor) => [
                'id' => $floor->id,
                'name' => $floor->name,
                'rooms' => $rooms->get($floor->id)->map(fn (Room $room) => RoomCards::fromRoom($room))->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Rooms per status across the whole hotel, every status present.
     *
     * @return array<string, int>
     */
    private function counts(): array
    {
        $counts = Room::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(RoomStatus::cases())
            ->mapWithKeys(fn (RoomStatus $status) => [$status->value => (int) ($counts[$status->value] ?? 0)])
            ->all();
    }

    /**
     * The room panel: the card plus open task, open problems, open requests, latest records and what the user may do.
     *
     * @return array<string, mixed>|null
     */
    private function detail(int $roomId, User $user): ?array
    {
        $room = Room::query()
            ->with([
                'category:id,name',
                'floor:id,name',
                'currentHousekeeper:id,name',
                'latestChange.user:id,name',
                'openTask.housekeeper',
                'problemReports' => fn (HasMany $query) => $query
                    ->where('status', ProblemReportStatus::Open)
                    ->with(['reporter:id,name', 'onBehalfOf:id,name', 'photos'])
                    ->latest()
                    ->latest('id'),
                'statusRecords' => fn (HasMany $query) => $query
                    ->with(['user:id,name', 'onBehalfOf:id,name', 'subjectUser:id,name'])
                    ->latest()
                    ->latest('id')
                    ->limit(30),
            ])
            ->withExists(['problemReports as has_open_problem' => fn (Builder $query) => $query->where('status', ProblemReportStatus::Open)])
            ->find($roomId);

        if ($room === null) {
            return null;
        }

        $task = $room->openTask;

        $requests = StaffRequest::query()
            ->with(['sender:id,name', 'onBehalfOf:id,name'])
            ->whereBelongsTo($room)
            ->whereIn('status', [StaffRequestStatus::Open, StaffRequestStatus::Confirmed])
            ->latest()
            ->latest('id')
            ->get();

        return RoomCards::fromRoom($room) + [
            'floor' => $room->floor->name,
            'notes' => $user->can('manageSetup', Room::class) ? $room->notes : null,
            'openTask' => $task ? [
                'id' => $task->id,
                'type' => $task->type->value,
                'status' => $task->status->value,
                'housekeeper' => ['id' => $task->housekeeper->id, 'name' => $task->housekeeper->name],
                'assignedAt' => $task->assigned_at->toIso8601String(),
                'startedAt' => $task->started_at?->toIso8601String(),
                'etaAt' => $task->eta_at?->toIso8601String(),
                'finishedAt' => $task->finished_at?->toIso8601String(),
                'sendBackNote' => $task->send_back_note,
            ] : null,
            'openProblems' => $room->problemReports->map(fn (ProblemReport $report) => [
                'id' => $report->id,
                'description' => $report->description,
                'reportedBy' => $report->reporter->name,
                'onBehalfOf' => $report->onBehalfOf?->name,
                'createdAt' => $report->created_at->toIso8601String(),
                'photos' => $report->photos->map(fn (ProblemReportPhoto $photo) => [
                    'id' => $photo->id,
                    'url' => $photo->url(),
                    'name' => $photo->original_name,
                ])->values()->all(),
            ])->values()->all(),
            'openRequests' => $requests->map(fn (StaffRequest $staffRequest) => [
                'id' => $staffRequest->id,
                'message' => $staffRequest->message,
                'from' => $staffRequest->sender->name,
                'onBehalfOf' => $staffRequest->onBehalfOf?->name,
                'toSide' => $staffRequest->to_side->value,
                'status' => $staffRequest->status->value,
                'createdAt' => $staffRequest->created_at->toIso8601String(),
            ])->values()->all(),
            'records' => $room->statusRecords->map(fn (StatusRecord $record) => [
                'id' => $record->id,
                'event' => $record->event->label(),
                'from' => $record->from_status?->value,
                'to' => $record->to_status?->value,
                'by' => $record->user->name,
                'onBehalfOf' => $record->onBehalfOf?->name,
                'subject' => $record->subjectUser?->name,
                'note' => $record->note,
                'at' => $record->created_at->toIso8601String(),
            ])->values()->all(),
            'can' => $this->abilities($room, $task, $user),
        ];
    }

    /**
     * What the user may do to the room as it stands, from the policies.
     *
     * @return array<string, bool>
     */
    private function abilities(Room $room, ?CleaningTask $task, User $user): array
    {
        $status = $room->status;
        $taskAssigned = $task?->status === CleaningTaskStatus::Assigned;

        $assignable = match ($status) {
            RoomStatus::Dirty => $task === null,
            RoomStatus::Assigned => $taskAssigned && $task->type === CleaningTaskType::Checkout,
            RoomStatus::Occupied => $task === null || ($taskAssigned && $task->type === CleaningTaskType::StayOver),
            default => false,
        };

        return [
            'edit' => $user->can('manageSetup', Room::class),
            'occupy' => $status === RoomStatus::Ready && $user->can('markOccupied', Room::class),
            'checkOut' => $status === RoomStatus::Occupied && $user->can('checkOut', Room::class),
            'urgent' => in_array($status, [RoomStatus::Dirty, RoomStatus::Assigned, RoomStatus::Cleaning], true)
                && $user->can('setUrgent', Room::class),
            'outOfOrder' => in_array($status, [RoomStatus::Occupied, RoomStatus::Dirty, RoomStatus::Assigned, RoomStatus::Inspection, RoomStatus::Ready], true)
                && $user->can('setOutOfOrder', Room::class),
            'clearOutOfOrder' => $status === RoomStatus::OutOfOrder && $user->can('clearOutOfOrder', Room::class),
            'assign' => $assignable && $user->can('assign', Room::class),
            'unassign' => $taskAssigned && $user->can('unassign', Room::class),
            'approve' => $task?->status === CleaningTaskStatus::Inspection && $user->can('inspect', CleaningTask::class),
            'sendBack' => $task?->status === CleaningTaskStatus::Inspection && $user->can('inspect', CleaningTask::class),
            'onBehalf' => $task !== null && $user->can('actOnBehalf', $task),
            'reportProblem' => $user->can('create', ProblemReport::class),
        ];
    }
}
