<?php

namespace App\Actions\Requests;

use App\Enums\RequestSide;
use App\Models\Room;
use App\Models\StaffRequest;
use App\Models\User;
use App\Notifications\StaffRequestReceived;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Sends a request to the other side of the hotel: to one named person, or to whoever is on duty for that side.
 * The sender never notifies themselves.
 */
class SendStaffRequest
{
    public function __construct(private DutyRouter $router) {}

    public function handle(
        User $from,
        RequestSide|string $toSide,
        string $message,
        ?Room $room = null,
        ?User $toUser = null,
        ?User $onBehalfOf = null,
    ): StaffRequest {
        $toSide = RequestSide::from($toSide instanceof RequestSide ? $toSide->value : $toSide);

        $request = StaffRequest::create([
            'from_user_id' => $from->id,
            'on_behalf_of_id' => $onBehalfOf?->id,
            'to_side' => $toSide,
            'to_user_id' => $toUser?->id,
            'room_id' => $room?->id,
            'message' => $message,
        ]);

        $request->setRelation('sender', $from)->setRelation('onBehalfOf', $onBehalfOf)->setRelation('room', $room);

        $recipients = $this->recipients($toSide, $toUser)->reject(fn (User $user) => $user->is($from));

        Notification::send($recipients, new StaffRequestReceived($request));

        return $request;
    }

    /**
     * @return Collection<int, User>
     */
    private function recipients(RequestSide $side, ?User $toUser): Collection
    {
        if ($toUser !== null) {
            return collect([$toUser]);
        }

        return match ($side) {
            RequestSide::FrontOffice => $this->router->frontOfficeRecipients(),
            RequestSide::Housekeeping => $this->router->housekeepingRecipients(),
        };
    }
}
