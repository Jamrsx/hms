<?php

namespace App\Models;

use App\Enums\CleaningTaskStatus;
use App\Enums\RoomStatus;
use App\Enums\StatusEvent;
use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $number
 * @property string $qr_code Fixed code printed on the room's QR sticker
 * @property int $floor_id
 * @property int|null $category_id
 * @property RoomStatus $status
 * @property int|null $current_housekeeper_id
 * @property Carbon|null $eta_at
 * @property bool $is_urgent
 * @property int|null $urgent_raised_by
 * @property Carbon|null $urgent_raised_at
 * @property string|null $urgent_note Why the room is urgent, such as "Guest waiting at the lobby"
 * @property Carbon|null $urgent_until When the urgent room is needed by
 * @property string|null $notes
 * @property-read bool|null $has_open_problem
 */
#[Fillable(['number', 'floor_id', 'category_id', 'notes'])]
class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'ready',
        'is_urgent' => false,
    ];

    protected static function booted(): void
    {
        static::creating(function (Room $room): void {
            $room->qr_code ??= Str::lower(Str::random(24));
        });
    }

    /**
     * The text inside the room's printed QR code.
     */
    public function qrPayload(): string
    {
        return 'HMS-ROOM:'.$this->qr_code;
    }

    /**
     * The room a scanned QR code belongs to, or null when it isn't a room code.
     */
    public static function findByQr(string $scanned): ?self
    {
        $code = Str::after(trim($scanned), 'HMS-ROOM:');

        return $code === '' ? null : self::query()->where('qr_code', $code)->first();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RoomStatus::class,
            'eta_at' => 'datetime',
            'is_urgent' => 'boolean',
            'urgent_raised_at' => 'datetime',
            'urgent_until' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Floor, $this>
     */
    public function floor(): BelongsTo
    {
        return $this->belongsTo(Floor::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function currentHousekeeper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'current_housekeeper_id');
    }

    /**
     * @return HasMany<CleaningTask, $this>
     */
    public function cleaningTasks(): HasMany
    {
        return $this->hasMany(CleaningTask::class);
    }

    /**
     * The single task still in progress (Assigned, Cleaning or Inspection), if any.
     *
     * @return HasOne<CleaningTask, $this>
     */
    public function openTask(): HasOne
    {
        return $this->hasOne(CleaningTask::class)->whereIn('status', CleaningTaskStatus::open());
    }

    /**
     * @return HasMany<ProblemReport, $this>
     */
    public function problemReports(): HasMany
    {
        return $this->hasMany(ProblemReport::class);
    }

    /**
     * @return HasMany<StatusRecord, $this>
     */
    public function statusRecords(): HasMany
    {
        return $this->hasMany(StatusRecord::class);
    }

    /**
     * Who last moved the room on, and when. Urgent and ETA events only annotate the room, so they never reset its age.
     *
     * @return HasOne<StatusRecord, $this>
     */
    public function latestChange(): HasOne
    {
        return $this->hasOne(StatusRecord::class)->ofMany(
            ['id' => 'max'],
            fn (Builder $query) => $query->whereNotIn('event', [
                StatusEvent::UrgentRaised,
                StatusEvent::UrgentCleared,
                StatusEvent::EtaSet,
            ]),
        );
    }
}
