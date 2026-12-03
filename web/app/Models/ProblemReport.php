<?php

namespace App\Models;

use App\Enums\ProblemReportStatus;
use Database\Factories\ProblemReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A problem seen in a room, with photos. Created by App\Actions\Problems\SubmitProblemReport and closed by
 * ResolveProblemReport.
 *
 * @property int $id
 * @property int $room_id
 * @property string $kind damaged, missing, repair or other
 * @property int $reported_by
 * @property int|null $on_behalf_of_id
 * @property string $description
 * @property ProblemReportStatus $status
 * @property int|null $resolved_by
 * @property Carbon|null $resolved_at
 * @property string|null $resolution_note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['room_id', 'kind', 'reported_by', 'on_behalf_of_id', 'description'])]
class ProblemReport extends Model
{
    /** @use HasFactory<ProblemReportFactory> */
    use HasFactory;

    /** Kinds of problem, so Front Office can tell a missing item (to charge or report) from a repair. */
    public const KINDS = [
        'damaged' => 'Damaged',
        'missing' => 'Missing item',
        'repair' => 'Needs repair',
        'other' => 'Other',
    ];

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
            'status' => ProblemReportStatus::class,
            'resolved_at' => 'datetime',
        ];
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
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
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
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * @return HasMany<ProblemReportPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(ProblemReportPhoto::class);
    }
}
