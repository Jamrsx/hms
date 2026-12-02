<?php

namespace App\Console\Commands;

use App\Models\CleaningPhoto;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Cleaning photos are only needed for the inspection, so they are deleted after 30 days.
 * Problem report photos are a different table and are kept.
 */
#[Signature('hms:prune-cleaning-photos {--days=30 : Delete photos older than this many days}')]
#[Description('Delete before and after cleaning photos older than 30 days')]
class PruneCleaningPhotos extends Command
{
    public function handle(): int
    {
        $cutoff = now()->subDays(max(1, (int) $this->option('days')));
        $deleted = 0;

        CleaningPhoto::query()->where('created_at', '<', $cutoff)->chunkById(200, function ($photos) use (&$deleted) {
            foreach ($photos as $photo) {
                Storage::disk('local')->delete($photo->path);
                $photo->delete();
                $deleted++;
            }
        });

        $this->info("Deleted {$deleted} cleaning photos.");

        return self::SUCCESS;
    }
}
