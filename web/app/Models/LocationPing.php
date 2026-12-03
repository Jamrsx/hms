<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One check-in: a housekeeper was at a room (or did a step in the app) at this time.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $room_id
 * @property int|null $device_id
 * @property string $action
 * @property Carbon $created_at
 */
class LocationPing extends Model
{
    public const UPDATED_AT = null;

    /** What each action reads as on the timeline. */
    public const LABELS = [
        'time_in' => 'Timed in',
        'time_out' => 'Timed out',
        'scan' => 'Scanned the room',
        'photo' => 'Took a photo',
        'start' => 'Started cleaning',
        'finish' => 'Finished cleaning',
        'refuse' => 'Do Not Disturb / refused',
        'problem' => 'Reported a problem',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /**
     * Saves a check-in. Repeats of the same action in the same room within a minute are skipped,
     * so five photos in a row make one line.
     */
    public static function record(User $user, string $action, ?Room $room = null, ?Device $device = null): void
    {
        $repeat = self::query()
            ->where('user_id', $user->id)
            ->where('action', $action)
            ->where('room_id', $room?->id)
            ->where('created_at', '>=', now()->subMinute())
            ->exists();

        if ($repeat) {
            return;
        }

        $ping = new self;
        $ping->forceFill([
            'user_id' => $user->id,
            'room_id' => $room?->id,
            'device_id' => $device?->id,
            'action' => $action,
            'created_at' => now(),
        ])->save();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
