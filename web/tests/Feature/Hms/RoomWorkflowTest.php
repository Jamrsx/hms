<?php

namespace Tests\Feature\Hms;

use App\Actions\Rooms\RoomWorkflow;
use App\Enums\CleaningTaskStatus;
use App\Enums\CleaningTaskType;
use App\Enums\RoomStatus;
use App\Exceptions\RoomTransitionException;
use App\Models\CleaningTask;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Tests\TestCase;

class RoomWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private RoomWorkflow $workflow;

    private User $fo;

    private User $supervisor;

    private User $housekeeper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workflow = $this->app->make(RoomWorkflow::class);
        $this->fo = User::factory()->frontOffice()->create();
        $this->supervisor = User::factory()->supervisor()->create();
        $this->housekeeper = User::factory()->housekeeper($this->supervisor)->create();
    }

    /**
     * A room in the given status whose open task (of the given type and status) belongs to the housekeeper.
     */
    private function taskIn(RoomStatus $roomStatus, CleaningTaskStatus $taskStatus, CleaningTaskType $type = CleaningTaskType::Checkout): CleaningTask
    {
        $room = Room::factory()->create([
            'status' => $roomStatus,
            'current_housekeeper_id' => $this->housekeeper->id,
        ]);

        return CleaningTask::factory()->for($room)->create([
            'type' => $type,
            'status' => $taskStatus,
            'housekeeper_id' => $this->housekeeper->id,
        ]);
    }

    public function test_full_checkout_cycle_ends_ready_without_housekeeper_or_urgent(): void
    {
        $this->freezeSecond();
        $room = Room::factory()->create(['status' => RoomStatus::Occupied]);

        $room = $this->workflow->checkOut($room, $this->fo);
        $this->assertSame(RoomStatus::Dirty, $room->status);

        $room = $this->workflow->raiseUrgent($room, $this->fo);

        $task = $this->workflow->assign($room, $this->housekeeper, $this->supervisor);
        $this->assertSame(RoomStatus::Assigned, $room->fresh()->status);
        $this->assertSame($this->housekeeper->id, $room->fresh()->current_housekeeper_id);

        $task = $this->workflow->start($task, now()->addMinutes(30), $this->housekeeper);
        $this->assertSame(RoomStatus::Cleaning, $room->fresh()->status);
        $this->assertTrue($room->fresh()->eta_at->equalTo(now()->addMinutes(30)));

        $task = $this->workflow->finish($task, $this->housekeeper);
        $this->assertSame(RoomStatus::Inspection, $room->fresh()->status);
        $this->assertNull($room->fresh()->eta_at);

        $task = $this->workflow->approve($task, $this->supervisor);

        $room->refresh();
        $this->assertSame(RoomStatus::Ready, $room->status);
        $this->assertNull($room->current_housekeeper_id);
        $this->assertFalse($room->is_urgent);
        $this->assertSame(CleaningTaskStatus::Approved, $task->status);
        $this->assertSame($this->supervisor->id, $task->inspected_by);
    }

    public function test_send_back_returns_room_to_same_housekeeper_with_note(): void
    {
        $task = $this->taskIn(RoomStatus::Inspection, CleaningTaskStatus::Inspection);

        $task = $this->workflow->sendBack($task, $this->supervisor, 'Bathroom missed');

        $this->assertSame(CleaningTaskStatus::Assigned, $task->status);
        $this->assertSame('Bathroom missed', $task->send_back_note);
        $this->assertSame($this->housekeeper->id, $task->housekeeper_id);
        $this->assertSame(RoomStatus::Assigned, $task->room->fresh()->status);
        $this->assertSame($this->housekeeper->id, $task->room->fresh()->current_housekeeper_id);
    }

    public function test_send_back_requires_a_note(): void
    {
        $task = $this->taskIn(RoomStatus::Inspection, CleaningTaskStatus::Inspection);

        $this->expectException(InvalidArgumentException::class);

        $this->workflow->sendBack($task, $this->supervisor, '   ');
    }

    public function test_stay_over_assignment_keeps_room_occupied(): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::Occupied]);

        $task = $this->workflow->assign($room, $this->housekeeper, $this->supervisor, CleaningTaskType::StayOver);

        $this->assertSame(CleaningTaskType::StayOver, $task->type);
        $this->assertSame(CleaningTaskStatus::Assigned, $task->status);
        $this->assertSame(RoomStatus::Occupied, $room->fresh()->status);
    }

    public function test_stay_over_approval_approves_task_and_room_stays_occupied(): void
    {
        $task = $this->taskIn(RoomStatus::Occupied, CleaningTaskStatus::Inspection, CleaningTaskType::StayOver);

        $task = $this->workflow->approve($task, $this->fo);

        $this->assertSame(CleaningTaskStatus::Approved, $task->status);
        $this->assertSame(RoomStatus::Occupied, $task->room->fresh()->status);
        $this->assertNull($task->room->fresh()->current_housekeeper_id);
    }

    public function test_refuse_marks_stay_over_task_refused(): void
    {
        $task = $this->taskIn(RoomStatus::Occupied, CleaningTaskStatus::Assigned, CleaningTaskType::StayOver);

        $task = $this->workflow->refuse($task, $this->supervisor, $this->housekeeper);

        $this->assertSame(CleaningTaskStatus::Refused, $task->status);
        $this->assertNotNull($task->refused_at);
        $this->assertNull($task->room->fresh()->current_housekeeper_id);
    }

    public function test_refuse_is_not_allowed_on_checkout_task(): void
    {
        $task = $this->taskIn(RoomStatus::Assigned, CleaningTaskStatus::Assigned);

        $this->expectException(RoomTransitionException::class);

        $this->workflow->refuse($task, $this->supervisor);
    }

    public function test_mark_occupied_from_dirty_is_not_allowed(): void
    {
        $room = Room::factory()->create(['number' => '101', 'status' => RoomStatus::Dirty]);

        $this->expectException(RoomTransitionException::class);
        $this->expectExceptionMessage("Room 101 can't be marked occupied while Dirty.");

        $this->workflow->markOccupied($room, $this->fo);
    }

    public function test_mark_occupied_from_ready(): void
    {
        $room = Room::factory()->create();

        $this->assertSame(RoomStatus::Occupied, $this->workflow->markOccupied($room, $this->fo)->status);
    }

    public function test_out_of_order_room_cannot_be_assigned(): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::OutOfOrder]);

        $this->expectException(RoomTransitionException::class);

        $this->workflow->assign($room, $this->housekeeper, $this->supervisor);
    }

    public function test_assigned_task_can_be_reassigned_to_another_housekeeper(): void
    {
        $other = User::factory()->housekeeper($this->supervisor)->create();
        $task = $this->taskIn(RoomStatus::Assigned, CleaningTaskStatus::Assigned);

        $reassigned = $this->workflow->assign($task->room, $other, $this->supervisor);

        $this->assertTrue($reassigned->is($task));
        $this->assertSame($other->id, $reassigned->housekeeper_id);
        $this->assertSame($other->id, $task->room->fresh()->current_housekeeper_id);
        $this->assertSame(RoomStatus::Assigned, $task->room->fresh()->status);
    }

    public function test_unassign_returns_room_to_dirty_and_cancels_task(): void
    {
        $task = $this->taskIn(RoomStatus::Assigned, CleaningTaskStatus::Assigned);

        $this->workflow->unassign($task->room, $this->supervisor);

        $this->assertSame(RoomStatus::Dirty, $task->room->fresh()->status);
        $this->assertNull($task->room->fresh()->current_housekeeper_id);
        $this->assertSame(CleaningTaskStatus::Cancelled, $task->fresh()->status);
    }

    public function test_update_eta_moves_room_and_task_eta(): void
    {
        $this->freezeSecond();
        $task = $this->taskIn(RoomStatus::Cleaning, CleaningTaskStatus::Cleaning);

        $task = $this->workflow->updateEta($task, now()->addHour(), $this->housekeeper);

        $this->assertTrue($task->eta_at->equalTo(now()->addHour()));
        $this->assertTrue($task->room->fresh()->eta_at->equalTo(now()->addHour()));
    }

    public function test_check_out_cancels_open_stay_over_task(): void
    {
        $task = $this->taskIn(RoomStatus::Occupied, CleaningTaskStatus::Assigned, CleaningTaskType::StayOver);

        $room = $this->workflow->checkOut($task->room, $this->fo);

        $this->assertSame(RoomStatus::Dirty, $room->status);
        $this->assertNull($room->current_housekeeper_id);
        $this->assertSame(CleaningTaskStatus::Cancelled, $task->fresh()->status);
    }

    public function test_urgent_cannot_be_raised_on_ready_room(): void
    {
        $room = Room::factory()->create();

        $this->expectException(RoomTransitionException::class);

        $this->workflow->raiseUrgent($room, $this->fo);
    }

    public function test_clear_urgent_resets_flag(): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::Dirty]);
        $room = $this->workflow->raiseUrgent($room, $this->fo);
        $this->assertTrue($room->is_urgent);
        $this->assertSame($this->fo->id, $room->urgent_raised_by);

        $room = $this->workflow->clearUrgent($room, $this->fo);

        $this->assertFalse($room->is_urgent);
        $this->assertNull($room->urgent_raised_by);
    }

    public function test_out_of_order_is_not_allowed_while_cleaning(): void
    {
        $task = $this->taskIn(RoomStatus::Cleaning, CleaningTaskStatus::Cleaning);

        $this->expectException(RoomTransitionException::class);

        $this->workflow->setOutOfOrder($task->room, $this->fo, 'Leak');
    }

    public function test_out_of_order_on_assigned_room_cancels_task(): void
    {
        $task = $this->taskIn(RoomStatus::Assigned, CleaningTaskStatus::Assigned);

        $room = $this->workflow->setOutOfOrder($task->room, $this->fo, 'Leak');

        $this->assertSame(RoomStatus::OutOfOrder, $room->status);
        $this->assertNull($room->current_housekeeper_id);
        $this->assertSame(CleaningTaskStatus::Cancelled, $task->fresh()->status);
        $this->assertNull($room->openTask);
    }

    public function test_clear_out_of_order_to_occupied_is_not_allowed(): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::OutOfOrder]);

        $this->expectException(RoomTransitionException::class);

        $this->workflow->clearOutOfOrder($room, $this->fo, RoomStatus::Occupied);
    }

    public function test_clear_out_of_order_to_dirty(): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::OutOfOrder]);

        $this->assertSame(RoomStatus::Dirty, $this->workflow->clearOutOfOrder($room, $this->fo, RoomStatus::Dirty)->status);
    }

    public function test_approve_on_room_changed_behind_its_back_is_rejected_as_stale(): void
    {
        $task = $this->taskIn(RoomStatus::Inspection, CleaningTaskStatus::Inspection);
        $room = $task->room;
        $this->assertSame(RoomStatus::Inspection, $room->status);

        Room::query()->whereKey($room->id)->update(['status' => RoomStatus::OutOfOrder->value]);

        try {
            $this->workflow->approve($task, $this->supervisor);
            $this->fail('Expected a RoomTransitionException.');
        } catch (RoomTransitionException $e) {
            $this->assertStringContainsString('changed', $e->getMessage());
        }

        $this->assertSame(RoomStatus::OutOfOrder, $room->fresh()->status);
        $this->assertSame(CleaningTaskStatus::Inspection, $task->fresh()->status);
    }

    public function test_open_task_is_the_single_unfinished_task(): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::Assigned]);
        CleaningTask::factory()->for($room)->create(['status' => CleaningTaskStatus::Approved]);
        $open = CleaningTask::factory()->for($room)->create(['status' => CleaningTaskStatus::Assigned]);

        $this->assertTrue($room->openTask->is($open));
        $this->assertCount(2, $room->cleaningTasks);
    }

    public function test_transition_exception_redirects_back_with_room_error(): void
    {
        $room = Room::factory()->create(['number' => '101']);
        Route::middleware('web')->post('/_test/room-transition', fn () => throw RoomTransitionException::stale($room));

        $this->actingAs($this->fo)
            ->from(route('setup.rooms.index'))
            ->post('/_test/room-transition')
            ->assertRedirect(route('setup.rooms.index'))
            ->assertSessionHasErrors(['room' => 'Room 101 changed — refresh and try again.']);
    }
}
