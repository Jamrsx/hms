<?php

namespace App\Console\Commands;

use App\Actions\Rooms\RoomWorkflow;
use App\Enums\CleaningTaskType;
use App\Enums\Role;
use App\Enums\RoomStatus;
use App\Exceptions\RoomTransitionException;
use App\Models\Floor;
use App\Models\Room;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every morning each occupied room gets a make-up (a light clean while the guest stays), assigned to its
 * floor's housekeeper. Their app rings; they start it, or record that the guest declined.
 */
#[Signature('hms:daily-makeup')]
#[Description('Assign today\'s make-up rooms to each floor\'s housekeeper')]
class AssignDailyMakeup extends Command
{
    public function handle(RoomWorkflow $workflow): int
    {
        // Recorded as assigned by Front Office, as if they had assigned it on the board.
        $frontOffice = User::query()->where('role', Role::FrontOffice)->where('is_active', true)->orderBy('id')->first();

        if ($frontOffice === null) {
            $this->warn('No active Front Office account to record the make-up under.');

            return self::SUCCESS;
        }

        $assigned = 0;

        $floors = Floor::query()->with('housekeeper')->whereNotNull('housekeeper_id')->get();

        foreach ($floors as $floor) {
            $housekeeper = $floor->housekeeper;

            if ($housekeeper === null || ! $housekeeper->is_active) {
                continue;
            }

            $rooms = Room::query()
                ->where('floor_id', $floor->id)
                ->where('status', RoomStatus::Occupied)
                ->whereDoesntHave('openTask')
                // Once a day: not again if today's make-up was already done or declined.
                ->whereDoesntHave('cleaningTasks', fn (Builder $query) => $query
                    ->where('type', CleaningTaskType::StayOver)
                    ->where('created_at', '>=', now()->startOfDay()))
                ->get();

            foreach ($rooms as $room) {
                try {
                    $workflow->assign($room, $housekeeper, $frontOffice, CleaningTaskType::StayOver);
                    $assigned++;
                } catch (RoomTransitionException) {
                    // The room changed in the meantime (checked out, out of order): nothing to make up.
                }
            }
        }

        $this->info("Assigned {$assigned} make-up rooms.");

        return self::SUCCESS;
    }
}
