<?php

namespace App\Models;

use App\Enums\RoomStatus;
use App\Enums\StatusEvent;
use Database\Factories\StatusRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only history row, written only through App\Actions\Rooms\StatusRecorder. Never updated or deleted.
 *
 * @property int $id
 * @property int|null $room_id
 * @property int $user_id
 * @property int|null $on_behalf_of_id
 * @property int|null $subject_user_id
 * @property StatusEvent $event
 * @property RoomStatus|null $from_status
 * @property RoomStatus|null $to_status
 * @property string|null $note
 * @property Carbon $created_at
 */
#[Fillable(['room_id', 'user_id', 'on_behalf_of_id', 'subject_user_id', 'event', 'from_status', 'to_status', 'note'])]
class StatusRecord extends Model
{
    /** @use HasFactory<StatusRecordFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => StatusEvent::class,
            'from_status' => RoomStatus::class,
            'to_status' => RoomStatus::class,
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw new LogicException('Status records are immutable and cannot be updated.');
        }

        return parent::save($options);
    }

    public function delete(): ?bool
    {
        throw new LogicException('Status records are immutable and cannot be deleted.');
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * The user who made the change.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function onBehalfOf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of_id');
    }

    /**
     * The user the event is about, e.g. the housekeeper assigned or timed in.
     *
     * @return BelongsTo<User, $this>
     */
    public function subjectUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }
}
