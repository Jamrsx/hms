<?php

namespace App\Models;

use Database\Factories\ProblemReportPhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A photo on the public disk under problem-reports/{report id}/.
 *
 * @property int $id
 * @property int $problem_report_id
 * @property string $path
 * @property string $original_name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['problem_report_id', 'path', 'original_name'])]
class ProblemReportPhoto extends Model
{
    /** @use HasFactory<ProblemReportPhotoFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<ProblemReport, $this>
     */
    public function problemReport(): BelongsTo
    {
        return $this->belongsTo(ProblemReport::class);
    }

    /**
     * Root-relative, so the photo loads on whichever address the site is opened from. The disk's own URL
     * is built from APP_URL.
     */
    public function url(): string
    {
        return route('problem-photos.show', $this, absolute: false);
    }
}
