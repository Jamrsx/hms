<?php

namespace App\Models;

use Database\Factories\ShiftFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A worker's time in / time out. Created and closed only by App\Actions\Shifts\ShiftManager.
 *
 * @property int $id
 * @property int $user_id
 * @property Carbon $timed_in_at
 * @property Carbon|null $timed_out_at
 * @property int $timed_in_by
 * @property int|null $timed_out_by
 * @property int|null $timed_in_device_id
 * @property int|null $timed_out_device_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Shift extends Model
{
    /** @use HasFactory<ShiftFactory> */
    use HasFactory;

    /** A shift longer than this many hours is flagged as probably forgotten. */
    public const LONG_AFTER_HOURS = 16;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'timed_in_at' => 'datetime',
            'timed_out_at' => 'datetime',
        ];
    }

    /**
     * Shifts not yet timed out.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNull('timed_out_at');
    }

    /**
     * Longer than 16 hours, open or closed.
     */
    public function isLong(): bool
    {
        return $this->timed_in_at->diffInMinutes($this->timed_out_at ?? now(), true) > self::LONG_AFTER_HOURS * 60;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function timedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'timed_in_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function timedOutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'timed_out_by');
    }

    /**
     * The mobile device used to time in; null when entered on the web.
     *
     * @return BelongsTo<Device, $this>
     */
    public function timedInDevice(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'timed_in_device_id');
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function timedOutDevice(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'timed_out_device_id');
    }
}
