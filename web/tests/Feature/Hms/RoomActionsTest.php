<?php

namespace Tests\Feature\Hms;

use App\Enums\CleaningTaskStatus;
use App\Enums\CleaningTaskType;
use App\Enums\RoomStatus;
use App\Enums\StatusEvent;
use App\Models\CleaningTask;
use App\Models\Room;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\RoomReadyForInspection;
use App\Notifications\RoomSentBack;
use App\Notifications\RoomUrgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RoomActionsTest extends TestCase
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
        $this->housekeeper = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Ana Reyes']);
    }

    private function timeIn(User $worker): void
    {
        Shift::factory()->create(['user_id' => $worker->id]);
    }

    /**
     * A room in the given status whose open task belongs to the housekeeper.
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

    public function test_front_office_checks_out_occupied_room(): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::Occupied]);

        $this->actingAs($this->fo)
            ->post(route('rooms.checked-out', $room), ['expected_status' => 'occupied'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(RoomStatus::Dirty, $room->fresh()->status);
        $this->assertDatabaseHas('status_records', [
            'room_id' => $room->id,
            'user_id' => $this->fo->id,
            'from_status' => 'occupied',
            'to_status' => 'dirty',
        ]);
    }

    public function test_supervisor_cannot_mark_room_occupied(): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::Ready]);

        $this->actingAs($this->supervisor)
            ->post(route('rooms.occupied', $room), ['expected_status' => 'ready'])
            ->assertForbidden();

        $this->assertSame(RoomStatus::Ready, $room->fresh()->status);
    }

    public function test_action_on_out_of_date_status_is_rejected_as_stale(): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::Dirty]);

        $this->actingAs($this->fo)
            ->post(route('rooms.occupied', $room), ['expected_status' => 'ready'])
            ->assertRedirect()
            ->assertSessionHasErrors(['room' => "Room {$room->number} changed — refresh and try again."]);

        $this->assertSame(RoomStatus::Dirty, $room->fresh()->status);
    }

    public function test_supervisor_sets_out_of_order_but_cannot_clear_it(): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::Dirty]);

        $this->actingAs($this->supervisor)
            ->post(route('rooms.out-of-order.set', $room), ['expected_status' => 'dirty', 'note' => 'Leaking pipe'])
            ->assertSessionHasNoErrors();
        $this->assertSame(RoomStatus::OutOfOrder, $room->fresh()->status);

        $this->actingAs($this->supervisor)
            ->post(route('rooms.out-of-order.clear', $room), ['expected_status' => 'out_of_order', 'to' => 'ready'])
            ->assertForbidden();

        $this->actingAs($this->fo)
            ->post(route('rooms.out-of-order.clear', $room), ['expected_status' => 'out_of_order', 'to' => 'ready'])
            ->assertSessionHasNoErrors();
        $this->assertSame(RoomStatus::Ready, $room->fresh()->status);
    }

    public function test_assign_to_housekeeper_not_timed_in_fails_with_message(): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::Dirty]);

        $this->actingAs($this->fo)
            ->post(route('rooms.assign'), [
                'room_ids' => [$room->id],
                'expected_status' => [$room->id => 'dirty'],
                'housekeeper_id' => $this->housekeeper->id,
                'type' => 'checkout',
            ])
            ->assertSessionHasErrors(['housekeeper_id' => "Ana Reyes isn't timed in."]);

        $this->assertSame(0, CleaningTask::count());
    }

    public function test_assign_with_a_status_the_room_has_left_is_refused_and_keeps_the_first_housekeeper(): void
    {
        $other = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Ben Torres']);
        $this->timeIn($this->housekeeper);
        $this->timeIn($other);
        $room = Room::factory()->create(['status' => RoomStatus::Dirty]);

        $this->actingAs($this->fo)
            ->post(route('rooms.assign'), [
                'room_ids' => [$room->id],
                'expected_status' => [$room->id => 'dirty'],
                'housekeeper_id' => $other->id,
                'type' => 'checkout',
            ])
            ->assertSessionHasNoErrors();

        // The supervisor's board still showed the room Dirty when they submitted.
        $this->actingAs($this->supervisor)
            ->post(route('rooms.assign'), [
                'room_ids' => [$room->id],
                'expected_status' => [$room->id => 'dirty'],
                'housekeeper_id' => $this->housekeeper->id,
                'type' => 'checkout',
            ])
            ->assertSessionHasErrors(['room' => "Room {$room->number} changed — refresh and try again."]);

        $room->refresh();
        $this->assertSame(RoomStatus::Assigned, $room->status);
        $this->assertSame($other->id, $room->current_housekeeper_id);
        $this->assertSame($other->id, $room->openTask->housekeeper_id);
        $this->assertSame(1, CleaningTask::count());
    }

    public function test_front_office_assigns_any_timed_in_housekeeper(): void
    {
        $this->timeIn($this->supervisor);
        $this->timeIn($this->housekeeper);
        $room = Room::factory()->create(['status' => RoomStatus::Dirty]);

        $this->actingAs($this->fo)
            ->post(route('rooms.assign'), [
                'room_ids' => [$room->id],
                'expected_status' => [$room->id => 'dirty'],
                'housekeeper_id' => $this->housekeeper->id,
                'type' => 'checkout',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(RoomStatus::Assigned, $room->fresh()->status);
        $this->assertSame($this->housekeeper->id, $room->openTask->housekeeper_id);
        $this->assertSame($this->fo->id, $room->openTask->assigned_by);
    }

    public function test_supervisor_cannot_assign_other_team_while_their_supervisor_is_on_shift(): void
    {
        $other = User::factory()->supervisor()->create();
        $this->timeIn($this->supervisor);
        $this->timeIn($this->housekeeper);
        $room = Room::factory()->create(['status' => RoomStatus::Dirty]);
        $payload = [
            'room_ids' => [$room->id],
            'expected_status' => [$room->id => 'dirty'],
            'housekeeper_id' => $this->housekeeper->id,
            'type' => 'checkout',
        ];

        $this->actingAs($other)
            ->post(route('rooms.assign'), $payload)
            ->assertSessionHasErrors(['housekeeper_id' => "Ana Reyes isn't on your team."]);
        $this->assertSame(RoomStatus::Dirty, $room->fresh()->status);

        $this->supervisor->currentShift->forceFill(['timed_out_at' => now(), 'timed_out_by' => $this->supervisor->id])->save();

        $this->actingAs($other)
            ->post(route('rooms.assign'), $payload)
            ->assertSessionHasNoErrors();
        $this->assertSame(RoomStatus::Assigned, $room->fresh()->status);
    }

    public function test_multi_assign_is_all_or_nothing(): void
    {
        $this->timeIn($this->housekeeper);
        $first = Room::factory()->create(['status' => RoomStatus::Dirty]);
        $second = Room::factory()->create(['status' => RoomStatus::Dirty]);
        $blocked = Room::factory()->create(['status' => RoomStatus::OutOfOrder]);

        $this->actingAs($this->supervisor)
            ->post(route('rooms.assign'), [
                'room_ids' => [$first->id, $second->id, $blocked->id],
                'expected_status' => [$first->id => 'dirty', $second->id => 'dirty', $blocked->id => 'out_of_order'],
                'housekeeper_id' => $this->housekeeper->id,
                'type' => 'checkout',
            ])
            ->assertSessionHasErrors('room');

        $this->assertSame(0, CleaningTask::count());
        $this->assertSame(RoomStatus::Dirty, $first->fresh()->status);
        $this->assertSame(RoomStatus::Dirty, $second->fresh()->status);
        $this->assertDatabaseCount('status_records', 0);
    }

    public function test_supervisor_unassigns_room(): void
    {
        $task = $this->taskIn(RoomStatus::Assigned, CleaningTaskStatus::Assigned);

        $this->actingAs($this->supervisor)
            ->post(route('rooms.unassign', $task->room_id), ['expected_status' => 'assigned'])
            ->assertSessionHasNoErrors();

        $this->assertSame(CleaningTaskStatus::Cancelled, $task->fresh()->status);
        $this->assertSame(RoomStatus::Dirty, $task->room->fresh()->status);
    }

    public function test_eta_must_be_between_five_minutes_and_eight_hours_ahead(): void
    {
        $this->travelTo(now()->setTime(10, 0));
        $task = $this->taskIn(RoomStatus::Assigned, CleaningTaskStatus::Assigned);
        $start = fn ($eta) => $this->actingAs($this->supervisor)
            ->post(route('tasks.start', $task), ['expected_status' => 'assigned', 'eta' => $eta->toIso8601String()]);

        $start(now()->addMinutes(2))->assertSessionHasErrors('eta');
        $start(now()->addHours(9))->assertSessionHasErrors('eta');
        $this->assertSame(CleaningTaskStatus::Assigned, $task->fresh()->status);

        $start(now()->addMinutes(40))->assertSessionHasNoErrors();
        $this->assertSame(CleaningTaskStatus::Cleaning, $task->fresh()->status);
        $this->assertTrue(now()->addMinutes(40)->equalTo($task->fresh()->eta_at));
    }

    public function test_supervisor_starting_on_behalf_records_the_housekeeper(): void
    {
        $task = $this->taskIn(RoomStatus::Assigned, CleaningTaskStatus::Assigned);

        $this->actingAs($this->supervisor)
            ->post(route('tasks.start', $task), ['expected_status' => 'assigned', 'eta' => now()->addMinutes(30)->toIso8601String()])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('status_records', [
            'room_id' => $task->room_id,
            'event' => StatusEvent::Started->value,
            'user_id' => $this->supervisor->id,
            'on_behalf_of_id' => $this->housekeeper->id,
        ]);
    }

    public function test_supervisor_updates_eta_and_marks_stay_over_refused_on_behalf(): void
    {
        $task = $this->taskIn(RoomStatus::Occupied, CleaningTaskStatus::Cleaning, CleaningTaskType::StayOver);
        $eta = now()->addHour()->startOfMinute();

        $this->actingAs($this->supervisor)
            ->post(route('tasks.eta', $task), ['expected_status' => 'occupied', 'eta' => $eta->toIso8601String()])
            ->assertSessionHasNoErrors();
        $this->assertTrue($eta->equalTo($task->fresh()->eta_at));

        $this->actingAs($this->supervisor)
            ->post(route('tasks.refuse', $task), ['expected_status' => 'occupied'])
            ->assertSessionHasNoErrors();

        $this->assertSame(CleaningTaskStatus::Refused, $task->fresh()->status);
        $this->assertDatabaseHas('status_records', [
            'event' => StatusEvent::Refused->value,
            'user_id' => $this->supervisor->id,
            'on_behalf_of_id' => $this->housekeeper->id,
        ]);
    }

    public function test_only_a_supervisor_covering_the_housekeeper_acts_on_behalf(): void
    {
        $task = $this->taskIn(RoomStatus::Assigned, CleaningTaskStatus::Assigned);
        $other = User::factory()->supervisor()->create();
        $this->timeIn($this->supervisor);
        $payload = ['expected_status' => 'assigned', 'eta' => now()->addMinutes(30)->toIso8601String()];

        $this->actingAs($this->fo)->post(route('tasks.start', $task), $payload)->assertForbidden();
        $this->actingAs($other)->post(route('tasks.start', $task), $payload)->assertForbidden();

        $this->assertSame(CleaningTaskStatus::Assigned, $task->fresh()->status);
    }

    public function test_finish_on_behalf_notifies_the_supervisor(): void
    {
        Notification::fake();
        $task = $this->taskIn(RoomStatus::Cleaning, CleaningTaskStatus::Cleaning);
        $this->timeIn($this->supervisor);

        $this->actingAs($this->supervisor)
            ->post(route('tasks.finish', $task), ['expected_status' => 'cleaning'])
            ->assertSessionHasNoErrors();

        $this->assertSame(RoomStatus::Inspection, $task->room->fresh()->status);
        Notification::assertSentTo($this->supervisor, RoomReadyForInspection::class, function ($notification) use ($task) {
            $data = $notification->toArray($this->supervisor);

            return $data['kind'] === 'room_ready_for_inspection'
                && $data['room_number'] === $task->room->number
                && $data['url'] === "/rooms?room={$task->room_id}";
        });
        Notification::assertNotSentTo($this->fo, RoomReadyForInspection::class);
    }

    public function test_ready_for_inspection_goes_to_front_office_when_supervisor_is_inactive(): void
    {
        Notification::fake();
        $task = $this->taskIn(RoomStatus::Cleaning, CleaningTaskStatus::Cleaning);
        $cover = User::factory()->supervisor()->create();
        $this->supervisor->forceFill(['is_active' => false])->save();

        $this->actingAs($cover)
            ->post(route('tasks.finish', $task), ['expected_status' => 'cleaning'])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($this->fo, RoomReadyForInspection::class);
        Notification::assertNotSentTo($this->supervisor, RoomReadyForInspection::class);
    }

    public function test_ready_for_inspection_goes_to_an_on_shift_supervisor_when_the_own_one_is_off_shift(): void
    {
        Notification::fake();
        $task = $this->taskIn(RoomStatus::Cleaning, CleaningTaskStatus::Cleaning);
        $cover = User::factory()->supervisor()->create();
        $this->timeIn($cover);

        $this->actingAs($cover)
            ->post(route('tasks.finish', $task), ['expected_status' => 'cleaning'])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($cover, RoomReadyForInspection::class);
        Notification::assertNotSentTo($this->supervisor, RoomReadyForInspection::class);
        Notification::assertNotSentTo($this->fo, RoomReadyForInspection::class);
    }

    public function test_front_office_approves_inspection_room_and_is_recorded_as_actor(): void
    {
        $task = $this->taskIn(RoomStatus::Inspection, CleaningTaskStatus::Inspection);

        $this->actingAs($this->fo)
            ->post(route('tasks.approve', $task), ['expected_status' => 'inspection'])
            ->assertSessionHasNoErrors();

        $this->assertSame(RoomStatus::Ready, $task->room->fresh()->status);
        $this->assertSame($this->fo->id, $task->fresh()->inspected_by);
        $this->assertDatabaseHas('status_records', [
            'room_id' => $task->room_id,
            'event' => StatusEvent::Approved->value,
            'user_id' => $this->fo->id,
            'on_behalf_of_id' => null,
        ]);
    }

    public function test_send_back_requires_note_and_notifies_housekeeper(): void
    {
        Notification::fake();
        $task = $this->taskIn(RoomStatus::Inspection, CleaningTaskStatus::Inspection);

        $this->actingAs($this->supervisor)
            ->post(route('tasks.send-back', $task), ['expected_status' => 'inspection', 'note' => ''])
            ->assertSessionHasErrors('note');
        $this->actingAs($this->supervisor)
            ->post(route('tasks.send-back', $task), ['expected_status' => 'inspection', 'note' => str_repeat('x', 501)])
            ->assertSessionHasErrors('note');
        Notification::assertNothingSent();

        $this->actingAs($this->supervisor)
            ->post(route('tasks.send-back', $task), ['expected_status' => 'inspection', 'note' => 'Bathroom missed'])
            ->assertSessionHasNoErrors();

        $this->assertSame(RoomStatus::Assigned, $task->room->fresh()->status);
        Notification::assertSentTo($this->housekeeper, RoomSentBack::class);
    }

    public function test_urgent_notifies_task_housekeeper_and_on_shift_supervisors(): void
    {
        Notification::fake();
        $task = $this->taskIn(RoomStatus::Assigned, CleaningTaskStatus::Assigned);
        $other = User::factory()->supervisor()->create();
        $offShift = User::factory()->supervisor()->create();
        $this->timeIn($this->supervisor);
        $this->timeIn($other);

        $this->actingAs($this->fo)
            ->post(route('rooms.urgent', $task->room_id), ['expected_status' => 'assigned', 'urgent' => true])
            ->assertSessionHasNoErrors();

        $this->assertTrue($task->room->fresh()->is_urgent);
        Notification::assertSentTo([$this->housekeeper, $this->supervisor, $other], RoomUrgent::class);
        Notification::assertNotSentTo($offShift, RoomUrgent::class);
        Notification::assertNotSentTo($this->fo, RoomUrgent::class);

        $this->actingAs($this->fo)
            ->post(route('rooms.urgent', $task->room_id), ['expected_status' => 'assigned', 'urgent' => false])
            ->assertSessionHasNoErrors();

        $this->assertFalse($task->room->fresh()->is_urgent);
        Notification::assertSentToTimes($this->housekeeper, RoomUrgent::class, 1);
    }

    public function test_urgent_without_an_open_task_notifies_the_housekeeping_recipients(): void
    {
        Notification::fake();
        $room = Room::factory()->create(['status' => RoomStatus::Dirty]);
        $this->timeIn($this->supervisor);

        $this->actingAs($this->fo)
            ->post(route('rooms.urgent', $room), ['expected_status' => 'dirty', 'urgent' => true])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($this->supervisor, RoomUrgent::class);
        Notification::assertNotSentTo($this->housekeeper, RoomUrgent::class);
        Notification::assertSentTimes(RoomUrgent::class, 1);
    }

    public function test_urgent_without_an_open_task_or_supervisor_on_shift_notifies_front_office(): void
    {
        Notification::fake();
        $room = Room::factory()->create(['status' => RoomStatus::Dirty]);

        $this->actingAs($this->fo)
            ->post(route('rooms.urgent', $room), ['expected_status' => 'dirty', 'urgent' => true])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($this->fo, RoomUrgent::class);
    }

    public function test_supervisor_cannot_raise_urgent(): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::Dirty]);

        $this->actingAs($this->supervisor)
            ->post(route('rooms.urgent', $room), ['expected_status' => 'dirty', 'urgent' => true])
            ->assertForbidden();
    }
}
