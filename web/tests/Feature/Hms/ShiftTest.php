<?php

namespace Tests\Feature\Hms;

use App\Actions\Shifts\ShiftManager;
use App\Enums\CleaningTaskStatus;
use App\Enums\RoomStatus;
use App\Enums\StatusEvent;
use App\Models\CleaningTask;
use App\Models\Room;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\QueueReturned;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ShiftTest extends TestCase
{
    use RefreshDatabase;

    private function taskFor(User $housekeeper, CleaningTaskStatus $status, RoomStatus $roomStatus): CleaningTask
    {
        $room = Room::factory()->create([
            'status' => $roomStatus,
            'current_housekeeper_id' => $housekeeper->id,
        ]);

        return CleaningTask::factory()->create([
            'room_id' => $room->id,
            'housekeeper_id' => $housekeeper->id,
            'assigned_by' => $housekeeper->supervisor_id,
            'status' => $status,
        ]);
    }

    public function test_supervisor_times_own_housekeeper_in(): void
    {
        $sup = User::factory()->supervisor()->create();
        $hk = User::factory()->housekeeper($sup)->create();

        $this->actingAs($sup)->post(route('shifts.time-in'), ['user_id' => $hk->id])->assertRedirect();

        $shift = $hk->currentShift;
        $this->assertNotNull($shift);
        $this->assertSame($sup->id, $shift->timed_in_by);
        $this->assertTrue($hk->fresh()->isOnShift());
        $this->assertDatabaseHas('status_records', [
            'event' => StatusEvent::ShiftIn->value,
            'user_id' => $sup->id,
            'subject_user_id' => $hk->id,
            'room_id' => null,
            'on_behalf_of_id' => null,
        ]);
    }

    public function test_other_supervisor_cannot_time_housekeeper_in(): void
    {
        $hk = User::factory()->housekeeper()->create();
        $other = User::factory()->supervisor()->create();

        $this->actingAs($other)->post(route('shifts.time-in'), ['user_id' => $hk->id])->assertForbidden();

        $this->assertSame(0, Shift::count());
    }

    public function test_front_office_cannot_time_others_in_or_out(): void
    {
        $hk = User::factory()->housekeeper()->create();
        $fo = User::factory()->frontOffice()->create();

        $this->actingAs($fo)->post(route('shifts.time-in'), ['user_id' => $hk->id])->assertForbidden();

        app(ShiftManager::class)->timeIn($hk, $hk);
        $this->actingAs($fo)->post(route('shifts.time-out'), ['user_id' => $hk->id])->assertForbidden();
    }

    public function test_supervisor_times_self_in_and_out(): void
    {
        $sup = User::factory()->supervisor()->create();

        $this->actingAs($sup)->post(route('shifts.time-in'), ['user_id' => $sup->id])->assertRedirect();
        $this->assertTrue($sup->fresh()->isOnShift());

        $this->actingAs($sup)->post(route('shifts.time-out'), ['user_id' => $sup->id])->assertRedirect();
        $this->assertFalse($sup->fresh()->isOnShift());
        $this->assertNotNull(Shift::first()->timed_out_at);
        $this->assertDatabaseHas('status_records', ['event' => StatusEvent::ShiftOut->value, 'subject_user_id' => $sup->id]);
    }

    public function test_supervisor_sees_own_time_in_and_time_out(): void
    {
        $this->freezeSecond();
        $sup = User::factory()->supervisor()->create();
        $in = now()->toIso8601String();

        $this->actingAs($sup)->post(route('shifts.time-in'), ['user_id' => $sup->id]);
        $this->get(route('team.index'))->assertInertia(fn ($page) => $page
            ->where('duty', ['onShift' => true, 'timedInAt' => $in, 'timedOutAt' => null])
            ->etc());

        $this->travel(8)->hours();
        $this->post(route('shifts.time-out'), ['user_id' => $sup->id]);
        $this->get(route('team.index'))->assertInertia(fn ($page) => $page
            ->where('duty', ['onShift' => false, 'timedInAt' => $in, 'timedOutAt' => now()->toIso8601String()])
            ->etc());
    }

    public function test_double_time_in_is_rejected(): void
    {
        $sup = User::factory()->supervisor()->create();
        $this->actingAs($sup)->post(route('shifts.time-in'), ['user_id' => $sup->id])->assertRedirect();

        $this->actingAs($sup)->post(route('shifts.time-in'), ['user_id' => $sup->id])
            ->assertRedirect()
            ->assertSessionHasErrors('shift');

        $this->assertSame(1, Shift::count());
    }

    public function test_time_out_returns_assigned_rooms_and_notifies_supervisor(): void
    {
        Notification::fake();
        $sup = User::factory()->supervisor()->create();
        $hk = User::factory()->housekeeper($sup)->create();
        app(ShiftManager::class)->timeIn($hk, $sup);
        $a = $this->taskFor($hk, CleaningTaskStatus::Assigned, RoomStatus::Assigned);
        $b = $this->taskFor($hk, CleaningTaskStatus::Assigned, RoomStatus::Assigned);

        $this->actingAs($sup)->post(route('shifts.time-out'), ['user_id' => $hk->id])->assertRedirect();

        $this->assertSame(RoomStatus::Dirty, $a->room->fresh()->status);
        $this->assertSame(RoomStatus::Dirty, $b->room->fresh()->status);
        $this->assertFalse($hk->fresh()->isOnShift());
        $this->assertSame($sup->id, Shift::first()->timed_out_by);

        Notification::assertSentTo($sup, QueueReturned::class, function (QueueReturned $n) use ($sup, $a, $b) {
            $data = $n->toArray($sup);

            return $n->via($sup) === ['database']
                && $data['kind'] === 'queue_returned'
                && $data['room_number'] === null
                && str_contains($data['body'], $a->room->number)
                && str_contains($data['body'], $b->room->number);
        });
    }

    public function test_time_out_while_cleaning_is_rejected(): void
    {
        Notification::fake();
        $sup = User::factory()->supervisor()->create();
        $hk = User::factory()->housekeeper($sup)->create();
        app(ShiftManager::class)->timeIn($hk, $hk);
        $task = $this->taskFor($hk, CleaningTaskStatus::Cleaning, RoomStatus::Cleaning);

        $this->actingAs($sup)->post(route('shifts.time-out'), ['user_id' => $hk->id])
            ->assertSessionHasErrors(['shift' => "Finish or hand off room {$task->room->number} first."]);

        $this->assertTrue($hk->fresh()->isOnShift());
        Notification::assertNothingSent();
    }

    public function test_deactivating_timed_in_housekeeper_closes_shift_and_unassigns_rooms(): void
    {
        $sup = User::factory()->supervisor()->create();
        $hk = User::factory()->housekeeper($sup)->create();
        app(ShiftManager::class)->timeIn($hk, $hk);
        $a = $this->taskFor($hk, CleaningTaskStatus::Assigned, RoomStatus::Assigned);
        $b = $this->taskFor($hk, CleaningTaskStatus::Assigned, RoomStatus::Assigned);

        $this->actingAs($sup)->post(route('staff.deactivate', $hk))->assertRedirect();

        $this->assertFalse($hk->fresh()->is_active);
        $this->assertFalse($hk->fresh()->isOnShift());
        $this->assertNotNull(Shift::first()->timed_out_at);
        $this->assertSame(RoomStatus::Dirty, $a->room->fresh()->status);
        $this->assertSame(RoomStatus::Dirty, $b->room->fresh()->status);
        $this->assertSame(CleaningTaskStatus::Cancelled, $a->fresh()->status);
        $this->assertSame(CleaningTaskStatus::Cancelled, $b->fresh()->status);
        $this->assertNull($b->room->fresh()->current_housekeeper_id);
    }

    public function test_front_office_deactivating_timed_in_supervisor_closes_shift(): void
    {
        $fo = User::factory()->frontOffice()->create();
        $sup = User::factory()->supervisor()->create();
        app(ShiftManager::class)->timeIn($sup, $sup);

        $this->actingAs($fo)->post(route('staff.deactivate', $sup))->assertRedirect();

        $this->assertFalse($sup->fresh()->isOnShift());
        $this->assertSame($fo->id, Shift::first()->timed_out_by);
    }

    public function test_deactivating_while_cleaning_fails_and_changes_nothing(): void
    {
        $sup = User::factory()->supervisor()->create();
        $hk = User::factory()->housekeeper($sup)->create();
        app(ShiftManager::class)->timeIn($hk, $hk);
        $queued = $this->taskFor($hk, CleaningTaskStatus::Assigned, RoomStatus::Assigned);
        $cleaning = $this->taskFor($hk, CleaningTaskStatus::Cleaning, RoomStatus::Cleaning);

        $this->actingAs($sup)->post(route('staff.deactivate', $hk))
            ->assertSessionHasErrors(['shift' => "Finish or hand off room {$cleaning->room->number} first."]);

        $this->assertTrue($hk->fresh()->is_active);
        $this->assertTrue($hk->fresh()->isOnShift());
        $this->assertSame(RoomStatus::Assigned, $queued->room->fresh()->status);
        $this->assertSame(CleaningTaskStatus::Assigned, $queued->fresh()->status);
    }

    public function test_shift_open_17_hours_is_long_and_supervisor_can_time_worker_out(): void
    {
        $sup = User::factory()->supervisor()->create();
        $hk = User::factory()->housekeeper($sup)->create();
        Shift::factory()->create([
            'user_id' => $hk->id,
            'timed_in_at' => now()->subHours(17),
            'timed_in_by' => $hk->id,
        ]);

        $this->actingAs($sup)->get(route('attendance.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('attendance/index')
                ->where('rows', fn ($rows) => collect($rows)->firstWhere('user_id', $hk->id)['is_long'] === true
                    && collect($rows)->firstWhere('user_id', $hk->id)['entered_by_other'] === false));

        $this->actingAs($sup)->post(route('shifts.time-out'), ['user_id' => $hk->id])->assertRedirect();

        $this->assertFalse($hk->fresh()->isOnShift());
        $this->assertTrue(Shift::first()->isLong());
    }

    public function test_attendance_lists_all_of_a_workers_shifts_from_today(): void
    {
        $sup = User::factory()->supervisor()->create();
        $hk = User::factory()->housekeeper($sup)->create();
        foreach ([8, 5, 2] as $hoursAgo) {
            Shift::factory()->closed()->create([
                'user_id' => $hk->id,
                'timed_in_at' => now()->subHours($hoursAgo),
                'timed_out_at' => now()->subHours($hoursAgo)->addHour(),
                'timed_in_by' => $hk->id,
                'timed_out_by' => $hk->id,
            ]);
        }

        $this->actingAs($sup)->get(route('attendance.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('shifts.data', 3)
                ->where('shifts.data.0.user_id', $hk->id)
                ->where('shifts.data.0.entered_by_other', false));
    }

    public function test_supervisor_time_out_on_behalf_is_flagged(): void
    {
        $sup = User::factory()->supervisor()->create();
        $hk = User::factory()->housekeeper($sup)->create();
        app(ShiftManager::class)->timeIn($hk, $hk);

        $this->actingAs($sup)->post(route('shifts.time-out'), ['user_id' => $hk->id])->assertRedirect();

        $this->actingAs($sup)->get(route('attendance.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('shifts.data.0.timed_in_by_other', false)
                ->where('shifts.data.0.timed_out_by_other', true)
                ->where('shifts.data.0.entered_by_other', true)
                ->where('shifts.data.0.timed_out_by_name', $sup->name));
    }

    public function test_attendance_scopes_rows_by_role(): void
    {
        $sup = User::factory()->supervisor()->create();
        $mine = User::factory()->housekeeper($sup)->create();
        $theirs = User::factory()->housekeeper()->create();
        $fo = User::factory()->frontOffice()->create();

        $this->actingAs($sup)->get(route('attendance.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('rows', fn ($rows) => collect($rows)->pluck('user_id')->sort()->values()->all() === collect([$sup->id, $mine->id])->sort()->values()->all()));

        $this->actingAs($fo)->get(route('attendance.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('rows', fn ($rows) => collect($rows)->pluck('user_id')->contains($theirs->id)
                    && ! collect($rows)->pluck('user_id')->contains($fo->id)));
    }
}
