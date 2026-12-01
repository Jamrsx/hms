<?php

namespace App\Actions\Rooms;

use App\Enums\RoomStatus;
use App\Enums\StatusEvent;
use App\Models\Room;
use App\Models\StatusRecord;
use App\Models\User;

/**
 * The only writer of status records. Callers run it inside the transaction that makes the change.
 */
class StatusRecorder
{
    public function record(
        StatusEvent $event,
        User $actor,
        ?Room $room = null,
        ?RoomStatus $from = null,
        ?RoomStatus $to = null,
        ?User $subject = null,
        ?User $onBehalfOf = null,
        ?string $note = null,
    ): StatusRecord {
        return StatusRecord::create([
            'room_id' => $room?->id,
            'user_id' => $actor->id,
            'on_behalf_of_id' => $onBehalfOf?->id,
            'subject_user_id' => $subject?->id,
            'event' => $event,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
        ]);
    }
}
