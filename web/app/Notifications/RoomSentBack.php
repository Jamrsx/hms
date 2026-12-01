<?php

namespace App\Notifications;

use App\Models\Room;
use App\Support\LocalUrl;
use Illuminate\Notifications\Notification;

/**
 * An inspector sent a room back to its housekeeper with a note.
 */
class RoomSentBack extends Notification
{
    public function __construct(private Room $room, private string $inspectorName, private string $note) {}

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
            'kind' => 'room_sent_back',
            'title' => "Room {$this->room->number} was sent back",
            'body' => "{$this->inspectorName}: {$this->note}",
            'room_number' => $this->room->number,
            'url' => LocalUrl::route('rooms.index', ['room' => $this->room->id]),
        ];
    }
}
