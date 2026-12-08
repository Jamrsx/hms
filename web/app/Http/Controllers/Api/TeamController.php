<?php

namespace App\Http\Controllers\Api;

use App\Actions\Problems\SubmitProblemReport;
use App\Actions\Requests\CompleteStaffRequest;
use App\Actions\Requests\ConfirmStaffRequest;
use App\Actions\Requests\DutyRouter;
use App\Actions\Requests\SendStaffRequest;
use App\Enums\RequestSide;
use App\Enums\StaffRequestStatus;
use App\Http\Controllers\Controller;
use App\Models\LocationPing;
use App\Models\ProblemReport;
use App\Models\Room;
use App\Models\StaffRequest;
use App\Models\User;
use App\Notifications\ProblemReported;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

/**
 * Problem reports and two-way requests from the mobile app. The app polls `poll` about every 10 seconds and
 * raises its own sound and vibration when something new arrives.
 */
class TeamController extends Controller
{
    /** How long finished requests stay in the app's list. */
    private const DONE_HOURS = 12;

    public function __construct(private CleaningController $cleaning) {}

    /**
     * Everything the app watches, in one call: the housekeeper's rooms and requests.
     */
    public function poll(Request $request): JsonResponse
    {
        return response()->json([
            'tasks' => $this->cleaning->index($request)->getData(true)['tasks'],
            'requests' => $this->requests($request->user()),
        ]);
    }

    public function problem(Request $request, SubmitProblemReport $submit, DutyRouter $router): JsonResponse
    {
        $validated = $request->validate([
            'room_id' => ['required', 'integer', Rule::exists('rooms', 'id')],
            'description' => ['required', 'string', 'max:1000'],
            'kind' => ['nullable', Rule::in(array_keys(ProblemReport::KINDS))],
            'photos' => ['nullable', 'array', 'max:3'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $room = Room::query()->findOrFail($validated['room_id']);
        $user = $request->user();

        $report = $submit->handle($room, $user, trim($validated['description']), $request->file('photos', []), kind: $validated['kind'] ?? 'damaged');
        LocationPing::record($user, 'problem', $room, $request->attributes->get('device'));

        Notification::send(
            $router->frontOfficeRecipients()->merge($router->housekeepingRecipients())->unique('id'),
            new ProblemReported($report, $room),
        );

        return response()->json(['message' => "Problem reported for Room {$room->number}. Front Office will see it."]);
    }

    public function send(Request $request, SendStaffRequest $send): JsonResponse
    {
        $validated = $request->validate([
            'to_side' => ['required', Rule::enum(RequestSide::class)],
            'message' => ['required', 'string', 'max:500'],
            'room_id' => ['nullable', 'integer', Rule::exists('rooms', 'id')],
        ]);

        $send->handle(
            $request->user(),
            $validated['to_side'],
            trim($validated['message']),
            isset($validated['room_id']) ? Room::query()->find($validated['room_id']) : null,
        );

        $to = RequestSide::from($validated['to_side']) === RequestSide::FrontOffice ? 'Front Office' : 'your supervisor';

        return response()->json([
            'message' => "Request sent to {$to}.",
            'requests' => $this->requests($request->user()),
        ]);
    }

    public function confirm(Request $request, StaffRequest $staffRequest, ConfirmStaffRequest $confirm): JsonResponse
    {
        Gate::authorize('confirm', $staffRequest);
        $confirm->handle($staffRequest, $request->user());

        return response()->json([
            'message' => 'Confirmed. The sender can see you got it.',
            'requests' => $this->requests($request->user()),
        ]);
    }

    public function complete(Request $request, StaffRequest $staffRequest, CompleteStaffRequest $complete): JsonResponse
    {
        Gate::authorize('complete', $staffRequest);
        $complete->handle($staffRequest, $request->user());

        return response()->json([
            'message' => 'Marked as done.',
            'requests' => $this->requests($request->user()),
        ]);
    }

    /**
     * Requests to this housekeeper by name, and the ones they sent; finished ones only for a while.
     *
     * @return list<array<string, mixed>>
     */
    private function requests(User $user): array
    {
        return StaffRequest::query()
            ->with(['sender:id,name', 'recipient:id,name', 'room:id,number', 'confirmer:id,name'])
            ->where(fn (Builder $query) => $query->where('to_user_id', $user->id)->orWhere('from_user_id', $user->id))
            ->where(fn (Builder $query) => $query
                ->where('status', '!=', StaffRequestStatus::Done)
                ->orWhere('done_at', '>=', now()->subHours(self::DONE_HOURS)))
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(fn (StaffRequest $item) => [
                'id' => $item->id,
                'incoming' => $item->to_user_id === $user->id,
                'message' => $item->message,
                'reply' => $item->reply,
                'room' => $item->room?->number,
                'status' => $item->status->value,
                'from' => $item->sender->name,
                'to' => $item->recipient?->name ?? ($item->to_side === RequestSide::FrontOffice ? 'Front Office' : 'Supervisor on duty'),
                'confirmed_by' => $item->confirmer?->name,
                'created_at' => $item->created_at?->toIso8601String(),
                'can_confirm' => Gate::forUser($user)->allows('confirm', $item),
                'can_complete' => Gate::forUser($user)->allows('complete', $item),
            ])
            ->values()
            ->all();
    }
}
