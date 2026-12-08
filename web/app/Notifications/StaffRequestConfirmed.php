<?php

namespace App\Notifications;

use App\Enums\StaffRequestStatus;
use App\Models\StaffRequest;
use App\Support\LocalUrl;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * The receiving side confirmed a request this person sent.
 */
class StaffRequestConfirmed extends Notification
{
    public function __construct(private StaffRequest $request, private string $confirmerName) {}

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
            'kind' => 'staff_request_confirmed',
            'title' => $this->request->status === StaffRequestStatus::Declined
                ? "{$this->confirmerName} declined your request"
                : "{$this->confirmerName} confirmed your request",
            'body' => Str::limit($this->request->reply ?? $this->request->message, 140),
            'room_number' => $this->request->room?->number,
            'url' => LocalUrl::route('requests.index', ['tab' => 'sent']),
        ];
    }
}
