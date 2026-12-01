<?php

namespace App\Notifications;

use App\Models\ProblemReport;
use App\Models\Room;
use App\Support\LocalUrl;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Someone filed a problem report, with photos, for a room.
 */
class ProblemReported extends Notification
{
    public function __construct(private ProblemReport $report, private Room $room) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{kind: string, title: string, body: string, room_number: ?string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'problem_reported',
            'title' => "Problem reported in room {$this->room->number}",
            'body' => Str::limit($this->report->description, 140),
            'room_number' => $this->room->number,
            'url' => LocalUrl::route('problems.index', ['room' => $this->room->id]),
        ];
    }
}
