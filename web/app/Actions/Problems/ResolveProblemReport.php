<?php

namespace App\Actions\Problems;

use App\Enums\ProblemReportStatus;
use App\Models\ProblemReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closes an open problem report.
 */
class ResolveProblemReport
{
    public function handle(ProblemReport $report, User $actor, ?string $note): ProblemReport
    {
        return DB::transaction(function () use ($report, $actor, $note) {
            $report = ProblemReport::query()->lockForUpdate()->findOrFail($report->id);

            if ($report->status === ProblemReportStatus::Resolved) {
                throw ValidationException::withMessages(['report' => 'This problem report is already resolved.']);
            }

            $report->forceFill([
                'status' => ProblemReportStatus::Resolved,
                'resolved_by' => $actor->id,
                'resolved_at' => now(),
                'resolution_note' => $note,
            ])->save();

            return $report;
        });
    }
}
