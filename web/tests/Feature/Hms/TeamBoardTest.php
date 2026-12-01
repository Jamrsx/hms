<?php

namespace Tests\Feature\Hms;

use App\Actions\Rooms\RoomWorkflow;
use App\Enums\CleaningTaskStatus;
use App\Enums\RoomStatus;
use App\Enums\StatusEvent;
use App\Models\CleaningTask;
use App\Models\Room;
use App\Models\Shift;
use App\Models\StatusRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeamBoardTest extends TestCase
{
    use RefreshDatabase;

    private User $fo;

    private User $supervisor;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fo = User::factory()->frontOffice()->create();
        $this->supervisor = User::factory()->supervisor()->create(['name' => 'Sam Cruz']);
        $this->other = User::factory()->supervisor()->create(['name' => 'Olga Lim']);
    }

    private function inspectionTask(User $housekeeper, string $number, bool $stayOver = false): CleaningTask
    {
        $room = Room::factory()->create([
            'number' => $number,
            'status' => $stayOver ? RoomStatus::Occupied : RoomStatus::Inspection,
            'current_housekeeper_id' => $housekeeper->id,
        ]);

        return CleaningTask::factory()->state($stayOver ? ['type' => 'stay_over'] : [])->create([
            'room_id' => $room->id,
            'housekeeper_id' => $housekeeper->id,
            'status' => CleaningTaskStatus::Inspection,
            'started_at' => now()->subMinutes(30),
            'finished_at' => now()->subMinutes(5),
        ]);
    }

    public function test_supervisor_home_redirects_to_the_team_board_and_front_office_keeps_the_dashboard(): void
    {
        $this->actingAs($this->supervisor)->get(route('dashboard'))->assertRedirect(route('team.index'));
        $this->actingAs($this->fo)->get(route('dashboard'))->assertOk();
    }

    public function test_team_board_is_for_supervisors_only(): void
    {
        $this->get(route('team.index'))->assertRedirect(route('login'));
        $this->actingAs($this->fo)->get(route('team.index'))->assertForbidden();
        $this->actingAs($this->supervisor)->get(route('team.index'))->assertOk();
    }

    public function test_team_board_shows_only_own_housekeepers_while_another_supervisor_is_on_shift(): void
    {
        Shift::factory()->create(['user_id' => $this->supervisor->id]);
        Shift::factory()->create(['user_id' => $this->other->id]);
        $ana = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Ana Reyes']);
        Shift::factory()->create(['user_id' => $ana->id]);
        User::factory()->housekeeper($this->supervisor)->create(['name' => 'Ben Off']);
        User::factory()->housekeeper($this->supervisor)->inactive()->create(['name' => 'Gone Away']);
        $theirs = User::factory()->housekeeper($this->other)->create(['name' => 'Theirs']);
        Shift::factory()->create(['user_id' => $theirs->id]);

        $this->actingAs($this->supervisor)
            ->get(route('team.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('team/index')
                ->where('me.onShift', true)
                ->has('me.since')
                ->has('team', 2)
                ->where('team.0.name', 'Ana Reyes')
                ->where('team.0.onShift', true)
                ->where('team.0.canTime', true)
                ->has('team.0.since')
                ->where('team.1.name', 'Ben Off')
                ->where('team.1.onShift', false)
                ->where('team.1.since', null)
                ->where('covering', []));
    }

    public function test_team_board_adds_the_covered_team_when_their_supervisor_is_off_shift(): void
    {
        Shift::factory()->create(['user_id' => $this->supervisor->id]);
        $mine = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Ana Reyes']);
        $theirs = User::factory()->housekeeper($this->other)->create(['name' => 'Theirs']);
        Shift::factory()->create(['user_id' => $theirs->id]);

        $this->actingAs($this->supervisor)
            ->get(route('team.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('team', 1)
                ->where('team.0.id', $mine->id)
                ->has('covering', 1)
                ->where('covering.0.id', $theirs->id)
                ->where('covering.0.supervisor', 'Olga Lim')
                ->where('covering.0.onShift', true)
                ->where('covering.0.canTime', false));
    }

    public function test_covering_is_hidden_while_i_am_off_shift_and_changes_no_permission(): void
    {
        $theirs = User::factory()->housekeeper($this->other)->create();
        Shift::factory()->create(['user_id' => $theirs->id]);

        $this->actingAs($this->supervisor)
            ->get(route('team.index'))
            ->assertInertia(fn (Assert $page) => $page->where('me.onShift', false)->where('covering', []));

        // Time-in never changes who may time whom: a covered housekeeper still cannot be timed by me.
        Shift::factory()->create(['user_id' => $this->supervisor->id]);
        $away = User::factory()->housekeeper($this->other)->create();
        $this->actingAs($this->supervisor)->post(route('shifts.time-in'), ['user_id' => $away->id])->assertForbidden();
    }

    public function test_team_rows_carry_the_current_room_and_queue(): void
    {
        $ana = User::factory()->housekeeper($this->supervisor)->create();
        Shift::factory()->create(['user_id' => $ana->id]);
        $room = Room::factory()->create(['number' => '210', 'status' => RoomStatus::Cleaning, 'current_housekeeper_id' => $ana->id]);
        CleaningTask::factory()->create([
            'room_id' => $room->id,
            'housekeeper_id' => $ana->id,
            'status' => CleaningTaskStatus::Cleaning,
            'started_at' => now()->subMinutes(10),
            'eta_at' => now()->addMinutes(15),
        ]);
        $queued = Room::factory()->create(['number' => '211', 'status' => RoomStatus::Assigned]);
        CleaningTask::factory()->create(['room_id' => $queued->id, 'housekeeper_id' => $ana->id]);

        $this->actingAs($this->supervisor)
            ->get(route('team.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('team.0.currentRoom.number', '210')
                ->where('team.0.currentRoom.id', $room->id)
                ->where('team.0.queue', ['211']));
    }

    public function test_inspections_default_to_my_teams_rooms_and_all_shows_everything(): void
    {
        $mine = User::factory()->housekeeper($this->supervisor)->create();
        $theirs = User::factory()->housekeeper($this->other)->create();
        $this->inspectionTask($mine, '101');
        $this->inspectionTask($theirs, '102');

        $this->actingAs($this->supervisor)
            ->get(route('inspections.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('inspections/index')
                ->where('all', false)
                ->has('rooms', 1)
                ->where('rooms.0.number', '101')
                ->has('rooms.0.taskId'));

        $this->actingAs($this->supervisor)
            ->get(route('inspections.index', ['all' => 1]))
            ->assertInertia(fn (Assert $page) => $page->where('all', true)->has('rooms', 2));

        $this->actingAs($this->fo)
            ->get(route('inspections.index'))
            ->assertInertia(fn (Assert $page) => $page->where('all', true)->has('rooms', 2));
    }

    public function test_stay_over_rooms_waiting_for_inspection_are_listed_although_the_room_is_occupied(): void
    {
        $mine = User::factory()->housekeeper($this->supervisor)->create();
        $this->inspectionTask($mine, '301', stayOver: true);
        Room::factory()->create(['number' => '302', 'status' => RoomStatus::Occupied]);

        $this->actingAs($this->supervisor)
            ->get(route('inspections.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('rooms', 1)
                ->where('rooms.0.number', '301')
                ->where('rooms.0.status', 'occupied')
                ->where('rooms.0.taskType', 'stay_over'));
    }

    public function test_a_stay_over_inspection_can_be_sent_back_from_the_queue(): void
    {
        $mine = User::factory()->housekeeper($this->supervisor)->create();
        $task = $this->inspectionTask($mine, '301', stayOver: true);

        $this->actingAs($this->supervisor)
            ->post(route('tasks.send-back', $task), ['expected_status' => 'occupied', 'note' => 'Towels'])
            ->assertRedirect();

        $this->assertSame(CleaningTaskStatus::Assigned, $task->fresh()->status);
    }

    public function test_inspections_are_for_front_office_and_supervisors(): void
    {
        $this->get(route('inspections.index'))->assertRedirect(route('login'));
        $this->actingAs($this->fo)->get(route('inspections.index'))->assertOk();
        $this->actingAs($this->supervisor)->get(route('inspections.index'))->assertOk();
    }

    public function test_the_housekeeping_screen_lists_stay_over_inspections_too(): void
    {
        $mine = User::factory()->housekeeper($this->supervisor)->create();
        $this->inspectionTask($mine, '301', stayOver: true);
        $this->inspectionTask($mine, '302');

        $this->actingAs($this->fo)
            ->get(route('housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('inspections', 2)
                ->where('inspections.0.number', '301')
                ->where('inspections.1.number', '302'));
    }

    public function test_send_back_records_the_housekeeper_as_subject(): void
    {
        $ana = User::factory()->housekeeper($this->supervisor)->create();
        $task = $this->inspectionTask($ana, '101');

        app(RoomWorkflow::class)->sendBack($task, $this->supervisor, 'Bathroom');

        $record = StatusRecord::query()->where('event', StatusEvent::SentBack)->sole();
        $this->assertSame($ana->id, $record->subject_user_id);
        $this->assertSame($this->supervisor->id, $record->user_id);
    }

    public function test_history_averages_minutes_and_counts_send_backs_per_housekeeper(): void
    {
        $ana = User::factory()->housekeeper($this->supervisor)->create();
        $ben = User::factory()->housekeeper($this->supervisor)->create();
        $outsider = User::factory()->housekeeper($this->other)->create();

        foreach ([20, 40] as $minutes) {
            CleaningTask::factory()->create([
                'room_id' => Room::factory()->create(),
                'housekeeper_id' => $ana->id,
                'status' => CleaningTaskStatus::Approved,
                'started_at' => now()->subMinutes(120),
                'finished_at' => now()->subMinutes(120 - $minutes),
                'worked_seconds' => $minutes * 60,
            ]);
        }
        // Outside the window and not approved: both ignored.
        CleaningTask::factory()->create([
            'room_id' => Room::factory()->create(),
            'housekeeper_id' => $ana->id,
            'status' => CleaningTaskStatus::Approved,
            'started_at' => now()->subDays(9),
            'finished_at' => now()->subDays(9)->addMinutes(100),
        ]);
        CleaningTask::factory()->create([
            'room_id' => Room::factory()->create(),
            'housekeeper_id' => $ana->id,
            'status' => CleaningTaskStatus::Inspection,
            'started_at' => now()->subHour(),
            'finished_at' => now()->subMinutes(30),
        ]);

        foreach ([$ana, $ana, $ben, $outsider] as $housekeeper) {
            StatusRecord::factory()->create([
                'room_id' => Room::factory()->create(),
                'user_id' => $this->supervisor->id,
                'subject_user_id' => $housekeeper->id,
                'event' => StatusEvent::SentBack,
            ]);
        }
        StatusRecord::factory()->create([
            'room_id' => Room::factory()->create(),
            'user_id' => $this->supervisor->id,
            'subject_user_id' => $ben->id,
            'event' => StatusEvent::Approved,
        ]);

        $this->actingAs($this->supervisor)
            ->get(route('staff.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('staff/index')
                ->has('history', 2)
                ->where("history.{$ana->id}.avgMinutes", 30)
                ->where("history.{$ana->id}.sendBacks", 2)
                ->has("history.{$ana->id}.roomsPerDay", 7)
                ->where("history.{$ben->id}.avgMinutes", null)
                ->where("history.{$ben->id}.sendBacks", 1));
    }

    public function test_average_is_the_total_working_time_across_send_backs(): void
    {
        $ana = User::factory()->housekeeper($this->supervisor)->create();
        $room = Room::factory()->create(['status' => RoomStatus::Dirty]);
        $workflow = app(RoomWorkflow::class);

        $this->travelTo(now()->setTime(10, 0));
        $task = $workflow->assign($room, $ana, $this->supervisor);
        $task = $workflow->start($task, now()->addHour(), $this->supervisor, $ana);
        $this->travel(40)->minutes();
        $task = $workflow->finish($task, $this->supervisor, $ana);
        $task = $workflow->sendBack($task, $this->supervisor, 'Bathroom');
        $this->travel(30)->minutes();
        $task = $workflow->start($task, now()->addHour(), $this->supervisor, $ana);
        $this->travel(5)->minutes();
        $task = $workflow->finish($task, $this->supervisor, $ana);
        $workflow->approve($task, $this->supervisor);

        $this->assertSame(45 * 60, $task->fresh()->worked_seconds);
        $this->actingAs($this->supervisor)
            ->get(route('staff.index'))
            ->assertInertia(fn (Assert $page) => $page->where("history.{$ana->id}.avgMinutes", 45));
    }

    public function test_reassigning_a_sent_back_task_to_another_housekeeper_starts_them_from_nothing(): void
    {
        $ana = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Ana Reyes']);
        $ben = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Ben Torres']);
        Shift::factory()->create(['user_id' => $ana->id]);
        Shift::factory()->create(['user_id' => $ben->id]);
        $room = Room::factory()->create(['number' => '501', 'status' => RoomStatus::Dirty]);
        $workflow = app(RoomWorkflow::class);

        $this->travelTo(now()->setTime(10, 0));
        $task = $workflow->assign($room, $ana, $this->supervisor);
        $task = $workflow->start($task, now()->addHour(), $this->supervisor, $ana);
        $this->travel(40)->minutes();
        $task = $workflow->finish($task, $this->supervisor, $ana);
        $task = $workflow->sendBack($task, $this->supervisor, 'Bathroom');

        // Same housekeeper again: nothing is reset.
        $same = $workflow->assign($room->fresh(), $ana, $this->supervisor);
        $this->assertSame(40 * 60, $same->fresh()->worked_seconds);
        $this->assertNotNull($same->fresh()->finished_at);

        $task = $workflow->assign($room->fresh(), $ben, $this->supervisor);
        $task = $task->fresh();
        $this->assertSame(0, $task->worked_seconds);
        $this->assertNull($task->started_at);
        $this->assertNull($task->finished_at);

        $this->actingAs($this->fo)
            ->get(route('housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('workers.1.name', $ben->name)
                ->where('workers.1.lastRoom', null)
                ->where('workers.0.lastRoom', null));

        $task = $workflow->start($task, now()->addHour(), $this->supervisor, $ben);
        $this->travel(10)->minutes();
        $task = $workflow->finish($task, $this->supervisor, $ben);
        $workflow->approve($task, $this->supervisor);

        $this->actingAs($this->supervisor)
            ->get(route('staff.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where("history.{$ben->id}.avgMinutes", 10)
                ->where("history.{$ana->id}.avgMinutes", null));
    }

    public function test_rooms_per_day_covers_the_last_seven_days_and_fills_empty_days_with_zero(): void
    {
        $this->travelTo(now()->setTime(15, 0));
        $ana = User::factory()->housekeeper($this->supervisor)->create();

        foreach ([now()->subMinute(), now()->subMinutes(2), now()->subDays(2)->setTime(10, 0), now()->subDays(7)->setTime(10, 0)] as $finished) {
            CleaningTask::factory()->create([
                'room_id' => Room::factory()->create(),
                'housekeeper_id' => $ana->id,
                'status' => CleaningTaskStatus::Approved,
                'started_at' => $finished->copy()->subMinutes(20),
                'finished_at' => $finished,
            ]);
        }

        $expected = collect(range(6, 0))->map(fn (int $ago) => [
            'date' => now()->subDays($ago)->toDateString(),
            'count' => match ($ago) {
                0 => 2,
                2 => 1,
                default => 0,
            },
        ])->all();

        $this->actingAs($this->supervisor)
            ->get(route('staff.index'))
            ->assertInertia(fn (Assert $page) => $page->where("history.{$ana->id}.roomsPerDay", $expected));
    }

    public function test_front_office_staff_screen_has_no_history(): void
    {
        $this->actingAs($this->fo)
            ->get(route('staff.index'))
            ->assertInertia(fn (Assert $page) => $page->where('history', []));
    }
}
