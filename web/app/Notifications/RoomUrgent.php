<?php

namespace App\Notifications;

use App\Models\Room;
use App\Support\LocalUrl;
use Illuminate\Notifications\Notification;

/**
 * Front Office marked a room urgent: clean it first.
 */
class RoomUrgent extends Notification
{
    public function __construct(private Room $room, private string $raisedBy) {}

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
            'kind' => 'room_urgent',
            'title' => "Room {$this->room->number} is urgent",
            'body' => "{$this->raisedBy} asked for room {$this->room->number} to be cleaned first.",
            'room_number' => $this->room->number,
            'url' => LocalUrl::route('rooms.index', ['room' => $this->room->id]),
        ];
    }
}
