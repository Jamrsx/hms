<?php

namespace App\Http\Controllers;

use App\Enums\StatusEvent;
use App\Models\Room;
use App\Models\StatusRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StatusRecordController extends Controller
{
    private const FILTERS = ['room', 'user', 'from', 'to', 'event'];

    /**
     * The read-only history log. This is a GET page, so a filter that fails validation is ignored and its
     * message is shown on the page instead of redirecting.
     */
    public function index(Request $request): Response
    {
        [$input, $errors, $valid] = $this->filters($request);

        $records = $this->query($valid)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (StatusRecord $record) => [
                'id' => $record->id,
                'at' => $record->created_at->toIso8601String(),
                'roomNumber' => $record->room?->number,
                'actor' => $record->user->name,
                'onBehalfOf' => $record->onBehalfOf?->name,
                'subject' => $record->subjectUser?->name,
                'event' => $record->event->label(),
                'from' => $record->from_status?->label(),
                'to' => $record->to_status?->label(),
                'fromKey' => $record->from_status?->value,
                'toKey' => $record->to_status?->value,
                'note' => $record->note,
            ]);

        return Inertia::render('records/index', [
            'records' => $records,
            'filters' => collect(self::FILTERS)
                ->mapWithKeys(fn (string $key) => [$key => is_string($input[$key] ?? null) ? $input[$key] : ''])
                ->all(),
            'filterErrors' => collect($errors->messages())->map(fn (array $messages) => $messages[0])->all(),
            'options' => [
                'rooms' => Room::query()->get(['id', 'number'])->sortBy('number', SORT_NATURAL)->values()
                    ->map(fn (Room $room) => ['id' => $room->id, 'number' => $room->number])->values(),
                'users' => User::query()->orderBy('name')->get(['id', 'name', 'is_active'])
                    ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name, 'active' => (bool) $user->is_active])->values(),
                'events' => collect(StatusEvent::cases())
                    ->map(fn (StatusEvent $event) => ['value' => $event->value, 'label' => $event->label()])->values(),
            ],
        ]);
    }

    /**
     * The records as a CSV file that opens in Excel, with the same filters as the page.
     */
    public function export(Request $request): StreamedResponse
    {
        [, , $valid] = $this->filters($request);
        $records = $this->query($valid)->orderByDesc('created_at')->orderByDesc('id');
        $name = 'status-records-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($records) {
            $out = fopen('php://output', 'w');
            // A byte-order mark so Excel reads names with accents correctly.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Date', 'Time', 'Room', 'Event', 'Status before', 'Status after', 'Done by', 'For', 'Housekeeper', 'Note']);

            $records->chunk(500, function ($chunk) use ($out) {
                foreach ($chunk as $record) {
                    fputcsv($out, [
                        $record->created_at->format('Y-m-d'),
                        $record->created_at->format('g:i A'),
                        $record->room?->number,
                        $record->event->label(),
                        $record->from_status?->label(),
                        $record->to_status?->label(),
                        $record->user->name,
                        $record->onBehalfOf?->name,
                        $record->subjectUser?->name,
                        $record->note,
                    ]);
                }
            });

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{0: array<string, mixed>, 1: MessageBag, 2: Collection<string, string>}
     */
    private function filters(Request $request): array
    {
        $input = $request->only(self::FILTERS);

        $validator = Validator::make($input, [
            'room' => ['nullable', 'integer', Rule::exists('rooms', 'id')],
            'user' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'event' => ['nullable', Rule::enum(StatusEvent::class)],
        ], [
            'room' => 'Pick a room from the list.',
            'user' => 'Pick a person from the list.',
            'from' => 'Enter the start date as a valid date.',
            'to.date_format' => 'Enter the end date as a valid date.',
            'to.after_or_equal' => 'The end date cannot be before the start date.',
            'event' => 'Pick an event from the list.',
        ]);

        $errors = $validator->errors();
        $valid = collect($input)
            ->filter(fn ($value, $key) => is_string($value) && $value !== '' && ! $errors->has($key));

        return [$input, $errors, $valid];
    }

    /**
     * @param  Collection<string, string>  $valid
     * @return Builder<StatusRecord>
     */
    private function query($valid): Builder
    {
        return StatusRecord::query()
            ->with(['room:id,number', 'user:id,name', 'onBehalfOf:id,name', 'subjectUser:id,name'])
            ->when($valid->has('room'), fn (Builder $query) => $query->where('room_id', $valid['room']))
            ->when($valid->has('user'), fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('user_id', $valid['user'])
                ->orWhere('subject_user_id', $valid['user'])
                ->orWhere('on_behalf_of_id', $valid['user'])))
            ->when($valid->has('event'), fn (Builder $query) => $query->where('event', $valid['event']))
            ->when($valid->has('from'), fn (Builder $query) => $query->where('created_at', '>=', $this->day($valid['from'])->startOfDay()))
            ->when($valid->has('to'), fn (Builder $query) => $query->where('created_at', '<=', $this->day($valid['to'])->endOfDay()));
    }

    private function day(string $date): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $date, config('app.timezone'));
    }
}
