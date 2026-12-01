<?php

namespace App\Notifications;

use App\Support\LocalUrl;
use Illuminate\Notifications\Notification;

/**
 * Tells a supervisor that rooms queued for a housekeeper went back to the dirty list on time out.
 */
class QueueReturned extends Notification
{
    /**
     * @param  list<string>  $roomNumbers
     */
    public function __construct(private string $housekeeperName, private array $roomNumbers) {}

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
        $count = count($this->roomNumbers);

        return [
            'kind' => 'queue_returned',
            'title' => "{$this->housekeeperName} timed out",
            'body' => ($count === 1 ? 'Room ' : 'Rooms ').implode(', ', $this->roomNumbers)
                .' returned to the dirty list.',
            'room_number' => null,
            'url' => LocalUrl::route('rooms.index'),
        ];
    }
}
