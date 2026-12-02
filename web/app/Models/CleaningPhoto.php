<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A before or after photo taken in the mobile app. Stored privately on the local disk.
 *
 * @property int $id
 * @property int $cleaning_task_id
 * @property string $kind before or after
 * @property string $path
 * @property int $taken_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CleaningPhoto extends Model
{
    public const BEFORE = 'before';

    public const AFTER = 'after';

    /** Most photos of one kind in one round of cleaning. */
    public const MAX_PER_KIND = 5;

    /**
     * @return BelongsTo<CleaningTask, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(CleaningTask::class, 'cleaning_task_id');
    }
}
