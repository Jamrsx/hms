<?php

namespace Tests\Feature\Hms;

use App\Actions\Rooms\RoomWorkflow;
use App\Actions\Rooms\StatusRecorder;
use App\Enums\RoomStatus;
use App\Enums\StatusEvent;
use App\Exceptions\RoomTransitionException;
use App\Models\CleaningTask;
use App\Models\Room;
use App\Models\StatusRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class StatusRecordTest extends TestCase
{
    use RefreshDatabase;

    private User $fo;

    private User $supervisor;

    private User $housekeeper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fo = User::factory()->frontOffice()->create();
        $this->supervisor = User::factory()->supervisor()->create();
        $this->housekeeper = User::factory()->housekeeper($this->supervisor)->create();
    }

    private function workflow(): RoomWorkflow
    {
        return $this->app->make(RoomWorkflow::class);
    }

    public function test_each_status_change_writes_one_record_with_statuses_and_actors(): void
    {
        $workflow = $this->workflow();
        $room = Room::factory()->create(['status' => RoomStatus::Occupied]);

        $room = $workflow->checkOut($room, $this->fo);
        $task = $workflow->assign($room, $this->housekeeper, $this->supervisor);
        $task = $workflow->start($task, now()->addMinutes(20), $this->supervisor, $this->housekeeper);
        $task = $workflow->finish($task, $this->housekeeper);
        $task = $workflow->sendBack($task, $this->fo, 'Mirror smudged');
        $task = $workflow->start($task, now()->addMinutes(10), $this->housekeeper);
        $task = $workflow->finish($task, $this->housekeeper);
        $workflow->approve($task, $this->fo);

        $rows = StatusRecord::query()->where('room_id', $room->id)->orderBy('id')->get()
            ->map(fn (StatusRecord $r) => [$r->event, $r->from_status, $r->to_status, $r->user_id, $r->on_behalf_of_id])
            ->all();

        $this->assertSame([
            [StatusEvent::StatusChanged, RoomStatus::Occupied, RoomStatus::Dirty, $this->fo->id, null],
            [StatusEvent::Assigned, RoomStatus::Dirty, RoomStatus::Assigned, $this->supervisor->id, null],
            [StatusEvent::Started, RoomStatus::Assigned, RoomStatus::Cleaning, $this->supervisor->id, $this->housekeeper->id],
            [StatusEvent::Finished, RoomStatus::Cleaning, RoomStatus::Inspection, $this->housekeeper->id, null],
            [StatusEvent::SentBack, RoomStatus::Inspection, RoomStatus::Assigned, $this->fo->id, null],
            [StatusEvent::Started, RoomStatus::Assigned, RoomStatus::Cleaning, $this->housekeeper->id, null],
            [StatusEvent::Finished, RoomStatus::Cleaning, RoomStatus::Inspection, $this->housekeeper->id, null],
            [StatusEvent::Approved, RoomStatus::Inspection, RoomStatus::Ready, $this->fo->id, null],
        ], $rows);

        $this->assertSame('Mirror smudged', StatusRecord::query()->where('event', StatusEvent::SentBack)->value('note'));
        $this->assertSame($this->housekeeper->id, StatusRecord::query()->where('event', StatusEvent::Assigned)->value('subject_user_id'));
    }

    public function test_events_without_a_status_change_record_null_statuses(): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::Dirty]);

        $this->workflow()->raiseUrgent($room, $this->fo);

        $record = StatusRecord::query()->sole();
        $this->assertSame(StatusEvent::UrgentRaised, $record->event);
        $this->assertNull($record->from_status);
        $this->assertNull($record->to_status);
    }

    public function test_reassignment_records_unassigned_and_assigned(): void
    {
        $other = User::factory()->housekeeper($this->supervisor)->create();
        $room = Room::factory()->create(['status' => RoomStatus::Assigned, 'current_housekeeper_id' => $this->housekeeper->id]);
        CleaningTask::factory()->for($room)->create(['housekeeper_id' => $this->housekeeper->id]);

        $this->workflow()->assign($room, $other, $this->supervisor);

        $rows = StatusRecord::query()->orderBy('id')->get()
            ->map(fn (StatusRecord $r) => [$r->event, $r->subject_user_id, $r->from_status, $r->to_status])
            ->all();
        $this->assertSame([
            [StatusEvent::Unassigned, $this->housekeeper->id, null, null],
            [StatusEvent::Assigned, $other->id, null, null],
        ], $rows);
    }

    public function test_existing_record_cannot_be_updated(): void
    {
        StatusRecord::factory()->create();

        $this->expectException(LogicException::class);

        StatusRecord::query()->first()->update(['note' => 'changed']);
    }

    public function test_existing_record_cannot_be_deleted(): void
    {
        $record = StatusRecord::factory()->create();

        try {
            $record->delete();
            $this->fail('Expected a LogicException.');
        } catch (LogicException) {
            $this->assertModelExists($record);
        }
    }

    public function test_rejected_transition_writes_no_record(): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::Dirty]);

        try {
            $this->workflow()->markOccupied($room, $this->fo);
        } catch (RoomTransitionException) {
        }

        $this->assertSame(0, StatusRecord::query()->count());
    }

    public function test_failure_after_recording_rolls_back_record_and_room_change(): void
    {
        $this->app->instance(StatusRecorder::class, new class extends StatusRecorder
        {
            public function record(StatusEvent $event, User $actor, ?Room $room = null, ?RoomStatus $from = null, ?RoomStatus $to = null, ?User $subject = null, ?User $onBehalfOf = null, ?string $note = null): StatusRecord
            {
                parent::record($event, $actor, $room, $from, $to, $subject, $onBehalfOf, $note);

                throw new RuntimeException('Recorder failed');
            }
        });
        $room = Room::factory()->create(['status' => RoomStatus::Dirty]);

        try {
            $this->workflow()->assign($room, $this->housekeeper, $this->supervisor);
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException) {
        }

        $this->assertSame(0, StatusRecord::query()->count());
        $this->assertSame(0, CleaningTask::query()->count());
        $this->assertSame(RoomStatus::Dirty, $room->fresh()->status);
    }
}
