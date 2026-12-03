<?php

namespace App\Actions\Problems;

use App\Actions\Rooms\RoomWorkflow;
use App\Models\ProblemReport;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Files a problem report with its photos, optionally taking the room out of order, in one transaction.
 * When anything fails the rows roll back and the photo files already written are deleted.
 */
class SubmitProblemReport
{
    public function __construct(private RoomWorkflow $workflow) {}

    /**
     * @param  array<int, UploadedFile>  $photos
     */
    public function handle(
        Room $room,
        User $actor,
        string $description,
        array $photos,
        ?User $onBehalfOf = null,
        bool $setOutOfOrder = false,
        string $kind = 'damaged',
    ): ProblemReport {
        $disk = Storage::disk('public');
        $written = [];

        try {
            return DB::transaction(function () use ($room, $actor, $description, $photos, $onBehalfOf, $setOutOfOrder, $kind, $disk, &$written) {
                $report = ProblemReport::create([
                    'room_id' => $room->id,
                    'kind' => $kind,
                    'reported_by' => $actor->id,
                    'on_behalf_of_id' => $onBehalfOf?->id,
                    'description' => $description,
                ]);

                foreach ($photos as $photo) {
                    $path = $disk->putFileAs("problem-reports/{$report->id}", $photo, Str::uuid().'.'.$photo->extension());

                    if ($path === false) {
                        throw new RuntimeException('A photo could not be stored.');
                    }

                    $written[] = $path;
                    $report->photos()->create(['path' => $path, 'original_name' => $photo->getClientOriginalName()]);
                }

                if ($setOutOfOrder) {
                    $this->workflow->setOutOfOrder($room, $actor, Str::limit("Problem report: {$description}", 500, ''));
                }

                return $report->load('photos');
            });
        } catch (Throwable $e) {
            $disk->delete($written);

            throw $e;
        }
    }
}
