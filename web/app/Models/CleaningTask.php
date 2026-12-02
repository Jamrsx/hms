<?php

namespace App\Models;

use App\Enums\CleaningTaskStatus;
use App\Enums\CleaningTaskType;
use Carbon\CarbonInterface;
use Database\Factories\CleaningTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Cleaning work on a room. Created and changed only by App\Actions\Rooms\RoomWorkflow.
 *
 * @property int $id
 * @property int $room_id
 * @property CleaningTaskType $type
 * @property CleaningTaskStatus $status
 * @property int $housekeeper_id
 * @property int $assigned_by
 * @property Carbon $assigned_at
 * @property Carbon|null $started_at
 * @property Carbon|null $eta_at
 * @property Carbon|null $finished_at
 * @property int $worked_seconds Total seconds spent cleaning, summed over every start-to-finish (send-backs included)
 * @property int|null $inspected_by
 * @property Carbon|null $inspected_at
 * @property string|null $send_back_note
 * @property Carbon|null $refused_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CleaningTask extends Model
{
    /** @use HasFactory<CleaningTaskFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CleaningTaskType::class,
            'status' => CleaningTaskStatus::class,
            'assigned_at' => 'datetime',
            'started_at' => 'datetime',
            'eta_at' => 'datetime',
            'finished_at' => 'datetime',
            'worked_seconds' => 'integer',
            'inspected_at' => 'datetime',
            'refused_at' => 'datetime',
        ];
    }

    /**
     * Tasks still in progress (Assigned, Cleaning or Inspection).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereIn('status', CleaningTaskStatus::open());
    }

    /**
     * @return HasMany<CleaningPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(CleaningPhoto::class);
    }

    /**
     * When this round of cleaning began: a send-back or a new assignment starts a new round, so older photos don't count.
     */
    public function roundStartedAt(): CarbonInterface
    {
        return $this->inspected_at !== null && $this->inspected_at->greaterThan($this->assigned_at)
            ? $this->inspected_at
            : $this->assigned_at;
    }

    /**
     * Photos of one kind taken in this round.
     */
    public function roundPhotoCount(string $kind): int
    {
        return $this->photos()->where('kind', $kind)->where('created_at', '>=', $this->roundStartedAt())->count();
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
    public function housekeeper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'housekeeper_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inspectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }
}
