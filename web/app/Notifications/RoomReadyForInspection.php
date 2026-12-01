<?php

namespace App\Notifications;

use App\Models\Room;
use App\Support\LocalUrl;
use Illuminate\Notifications\Notification;

/**
 * A housekeeper finished a room; it is waiting for inspection.
 */
class RoomReadyForInspection extends Notification
{
    public function __construct(private Room $room, private string $housekeeperName) {}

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
            'kind' => 'room_ready_for_inspection',
            'title' => "Room {$this->room->number} is ready for inspection",
            'body' => "{$this->housekeeperName} finished room {$this->room->number}.",
            'room_number' => $this->room->number,
            'url' => LocalUrl::route('rooms.index', ['room' => $this->room->id]),
        ];
    }
}
