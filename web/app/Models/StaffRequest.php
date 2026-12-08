<?php

namespace App\Models;

use App\Enums\RequestSide;
use App\Enums\StaffRequestStatus;
use Database\Factories\StaffRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A two-way request between Front Office and housekeeping (supervisors). Created by
 * App\Actions\Requests\SendStaffRequest, then confirmed by the receiving side and marked done.
 *
 * @property int $id
 * @property int $from_user_id
 * @property int|null $on_behalf_of_id
 * @property RequestSide $to_side
 * @property int|null $to_user_id
 * @property int|null $room_id
 * @property string $message
 * @property string|null $reply The answer: a note with the confirmation, or why it was declined
 * @property StaffRequestStatus $status
 * @property int|null $confirmed_by
 * @property Carbon|null $confirmed_at
 * @property int|null $done_by
 * @property Carbon|null $done_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['from_user_id', 'on_behalf_of_id', 'to_side', 'to_user_id', 'room_id', 'message'])]
class StaffRequest extends Model
{
    /** @use HasFactory<StaffRequestFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'open',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'to_side' => RequestSide::class,
            'status' => StaffRequestStatus::class,
            'confirmed_at' => 'datetime',
            'done_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function onBehalfOf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }
}
