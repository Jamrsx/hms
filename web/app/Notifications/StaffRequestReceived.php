<?php

namespace App\Notifications;

use App\Models\StaffRequest;
use App\Support\LocalUrl;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * A request addressed to this person or to their side of the hotel.
 */
class StaffRequestReceived extends Notification
{
    public function __construct(private StaffRequest $request) {}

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
        $from = $this->request->sender->name;

        if ($this->request->onBehalfOf !== null) {
            $from .= " for {$this->request->onBehalfOf->name}";
        }

        return [
            'kind' => 'staff_request_received',
            'title' => "New request from {$from}",
            'body' => Str::limit($this->request->message, 140),
            'room_number' => $this->request->room?->number,
            'url' => LocalUrl::route('requests.index'),
        ];
    }
}
