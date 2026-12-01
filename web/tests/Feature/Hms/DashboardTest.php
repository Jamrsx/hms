<?php

namespace Tests\Feature\Hms;

use App\Enums\CleaningTaskStatus;
use App\Enums\RoomStatus;
use App\Models\CleaningTask;
use App\Models\ProblemReport;
use App\Models\ProblemReportPhoto;
use App\Models\Room;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $fo;

    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fo = User::factory()->frontOffice()->create();
        $this->supervisor = User::factory()->supervisor()->create(['name' => 'Sam Cruz']);
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('housekeeping.index'))->assertRedirect(route('login'));
    }

    public function test_only_front_office_may_open_the_dashboard_and_housekeeping(): void
    {
        $this->actingAs($this->supervisor)->get(route('dashboard'))->assertRedirect(route('team.index'));
        $this->actingAs($this->supervisor)->get(route('housekeeping.index'))->assertForbidden();
        $this->actingAs($this->fo)->get(route('dashboard'))->assertOk();
        $this->actingAs($this->fo)->get(route('housekeeping.index'))->assertOk();
    }

    public function test_occupancy_leaves_out_of_order_rooms_out_of_the_total(): void
    {
        Room::factory()->count(2)->create(['status' => RoomStatus::Occupied]);
        Room::factory()->count(6)->create(['status' => RoomStatus::Ready]);
        Room::factory()->create(['status' => RoomStatus::Dirty]);
        Room::factory()->create(['status' => RoomStatus::OutOfOrder]);

        $this->actingAs($this->fo)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('occupancy', ['occupied' => 2, 'total' => 9, 'percent' => 22])
                ->where('ready', 6)
                ->where('notReady', 1));
    }

    public function test_an_empty_hotel_has_zero_occupancy(): void
    {
        $this->actingAs($this->fo)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('occupancy', ['occupied' => 0, 'total' => 0, 'percent' => 0])
                ->where('urgentRooms', [])
                ->where('openProblems', []));
    }

    public function test_urgent_rooms_and_open_problems_are_listed(): void
    {
        Room::factory()->create(['number' => '101', 'status' => RoomStatus::Dirty, 'is_urgent' => true]);
        Room::factory()->create(['number' => '102', 'status' => RoomStatus::Dirty]);
        $room = Room::factory()->create(['number' => '305']);
        $report = ProblemReport::factory()->create(['room_id' => $room->id, 'description' => 'Tap drips']);
        ProblemReportPhoto::factory()->count(2)->create(['problem_report_id' => $report->id]);
        ProblemReport::factory()->resolved()->create(['room_id' => $room->id]);

        $this->actingAs($this->fo)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('urgentRooms', 1)
                ->where('urgentRooms.0.number', '101')
                ->where('urgentRooms.0.isUrgent', true)
                ->has('openProblems', 1)
                ->where('openProblems.0.id', $report->id)
                ->where('openProblems.0.roomNumber', '305')
                ->where('openProblems.0.description', 'Tap drips')
                ->where('openProblems.0.photoCount', 2)
                ->has('openProblems.0.reportedAt'));
    }

    public function test_supervisors_on_duty_and_housekeepers_on_shift_list_only_open_shifts(): void
    {
        Shift::factory()->create(['user_id' => $this->supervisor->id]);
        $off = User::factory()->supervisor()->create();
        Shift::factory()->closed()->create(['user_id' => $off->id]);
        $housekeeper = User::factory()->housekeeper($this->supervisor)->create();
        Shift::factory()->create(['user_id' => $housekeeper->id]);
        $away = User::factory()->housekeeper($this->supervisor)->create();
        Shift::factory()->closed()->create(['user_id' => $away->id]);

        $this->actingAs($this->fo)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('supervisorsOnDuty', 1)
                ->where('supervisorsOnDuty.0.name', 'Sam Cruz')
                ->has('supervisorsOnDuty.0.since')
                ->has('housekeepersOnShift', 1)
                ->has('housekeepersOnShift.0.name')
                ->has('housekeepersOnShift.0.since'));
    }

    public function test_no_supervisor_on_duty_gives_an_empty_list(): void
    {
        $this->actingAs($this->fo)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('supervisorsOnDuty', []));
    }

    public function test_housekeeping_lists_only_on_shift_housekeepers_with_their_work(): void
    {
        $ana = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Ana Reyes']);
        Shift::factory()->create(['user_id' => $ana->id]);
        $off = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Off Duty']);
        Shift::factory()->closed()->create(['user_id' => $off->id]);
        User::factory()->housekeeper($this->supervisor)->create(['name' => 'Never Timed In']);

        $cleaning = Room::factory()->create(['number' => '210', 'status' => RoomStatus::Cleaning, 'current_housekeeper_id' => $ana->id]);
        CleaningTask::factory()->create([
            'room_id' => $cleaning->id,
            'housekeeper_id' => $ana->id,
            'status' => CleaningTaskStatus::Cleaning,
            'started_at' => now()->subMinutes(10),
            'eta_at' => now()->addMinutes(15),
        ]);
        $normal = Room::factory()->create(['number' => '211', 'status' => RoomStatus::Assigned]);
        CleaningTask::factory()->create(['room_id' => $normal->id, 'housekeeper_id' => $ana->id, 'assigned_at' => now()->subMinutes(5)]);
        $urgent = Room::factory()->create(['number' => '212', 'status' => RoomStatus::Assigned, 'is_urgent' => true]);
        CleaningTask::factory()->create(['room_id' => $urgent->id, 'housekeeper_id' => $ana->id, 'assigned_at' => now()]);
        $earlier = Room::factory()->create(['number' => '205', 'status' => RoomStatus::Inspection]);
        CleaningTask::factory()->create([
            'room_id' => $earlier->id,
            'housekeeper_id' => $ana->id,
            'status' => CleaningTaskStatus::Approved,
            'finished_at' => now()->subMinute(),
        ]);

        $this->actingAs($this->fo)
            ->get(route('housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('housekeeping/index')
                ->has('workers', 1)
                ->where('workers.0.id', $ana->id)
                ->where('workers.0.name', 'Ana Reyes')
                ->where('workers.0.supervisor', 'Sam Cruz')
                ->has('workers.0.since')
                ->where('workers.0.currentRoom.number', '210')
                ->has('workers.0.currentRoom.startedAt')
                ->has('workers.0.currentRoom.etaAt')
                ->where('workers.0.lastRoom.number', '205')
                ->where('workers.0.queue', ['212', '211'])
                ->where('workers.0.doneToday', 1));
    }

    public function test_a_worker_with_nothing_yet_has_no_current_or_last_room(): void
    {
        $ana = User::factory()->housekeeper($this->supervisor)->create();
        Shift::factory()->create(['user_id' => $ana->id]);

        $this->actingAs($this->fo)
            ->get(route('housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('workers.0.currentRoom', null)
                ->where('workers.0.lastRoom', null)
                ->where('workers.0.queue', [])
                ->where('workers.0.doneToday', 0));
    }

    public function test_done_today_counts_only_approved_tasks_finished_today(): void
    {
        $ana = User::factory()->housekeeper($this->supervisor)->create();
        Shift::factory()->create(['user_id' => $ana->id]);
        foreach ([now()->subMinute(), now()->subDay()->startOfDay()->subHour()] as $finished) {
            CleaningTask::factory()->create([
                'room_id' => Room::factory()->create(),
                'housekeeper_id' => $ana->id,
                'status' => CleaningTaskStatus::Approved,
                'finished_at' => $finished,
            ]);
        }
        CleaningTask::factory()->create([
            'room_id' => Room::factory()->state(['status' => RoomStatus::Inspection]),
            'housekeeper_id' => $ana->id,
            'status' => CleaningTaskStatus::Inspection,
            'finished_at' => now(),
        ]);

        $this->actingAs($this->fo)
            ->get(route('housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page->where('workers.0.doneToday', 1));
    }

    public function test_last_room_is_the_latest_finished_task_and_only_one_task_per_worker_is_loaded(): void
    {
        $ana = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Ana Reyes']);
        $ben = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Ben Torres']);
        Shift::factory()->create(['user_id' => $ana->id]);
        Shift::factory()->create(['user_id' => $ben->id]);
        $at = now()->subMinutes(30)->startOfSecond();

        foreach (['401' => 120, '402' => 90, '403' => 60] as $number => $minutesAgo) {
            CleaningTask::factory()->create([
                'room_id' => Room::factory()->create(['number' => $number]),
                'housekeeper_id' => $ana->id,
                'status' => CleaningTaskStatus::Approved,
                'finished_at' => now()->subMinutes($minutesAgo),
            ]);
        }
        // Two tasks finished at the same moment: the one recorded last wins.
        foreach (['404', '405'] as $number) {
            CleaningTask::factory()->create([
                'room_id' => Room::factory()->create(['number' => $number]),
                'housekeeper_id' => $ana->id,
                'status' => CleaningTaskStatus::Approved,
                'finished_at' => $at,
            ]);
        }
        CleaningTask::factory()->create([
            'room_id' => Room::factory()->create(['number' => '410']),
            'housekeeper_id' => $ben->id,
            'status' => CleaningTaskStatus::Approved,
            'finished_at' => now()->subMinutes(5),
        ]);

        $loaded = 0;
        CleaningTask::retrieved(function () use (&$loaded) {
            $loaded++;
        });

        $this->actingAs($this->fo)
            ->get(route('housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('workers.0.lastRoom.number', '405')
                ->where('workers.1.lastRoom.number', '410'));

        // One finished task per worker, not their whole history.
        $this->assertSame(2, $loaded);
    }

    public function test_unassigned_lists_only_dirty_rooms_urgent_first_and_housekeepers_are_on_shift_only(): void
    {
        Room::factory()->create(['number' => '110', 'status' => RoomStatus::Dirty]);
        Room::factory()->create(['number' => '102', 'status' => RoomStatus::Dirty]);
        Room::factory()->create(['number' => '205', 'status' => RoomStatus::Dirty, 'is_urgent' => true]);
        Room::factory()->create(['number' => '103', 'status' => RoomStatus::Assigned]);
        Room::factory()->create(['number' => '104', 'status' => RoomStatus::Ready]);
        $on = User::factory()->housekeeper($this->supervisor)->create(['name' => 'On Shift']);
        Shift::factory()->create(['user_id' => $on->id]);
        $off = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Off Shift']);
        Shift::factory()->closed()->create(['user_id' => $off->id]);
        User::factory()->housekeeper($this->supervisor)->create(['name' => 'Never In']);

        $this->actingAs($this->fo)
            ->get(route('housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('unassigned', 3)
                ->where('unassigned.0.number', '205')
                ->where('unassigned.1.number', '102')
                ->where('unassigned.2.number', '110')
                ->where('unassigned.0.status', 'dirty')
                ->has('assignableHousekeepers', 1)
                ->where('assignableHousekeepers.0', ['id' => $on->id, 'name' => 'On Shift']));
    }

    public function test_inspections_lists_rooms_waiting_for_inspection(): void
    {
        $waiting = Room::factory()->create(['number' => '301', 'status' => RoomStatus::Inspection]);
        CleaningTask::factory()->create([
            'room_id' => $waiting->id,
            'status' => CleaningTaskStatus::Inspection,
            'finished_at' => now(),
        ]);
        Room::factory()->create(['number' => '302', 'status' => RoomStatus::Ready]);

        $this->actingAs($this->fo)
            ->get(route('housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('inspections', 1)
                ->where('inspections.0.number', '301')
                ->where('inspections.0.status', 'inspection'));
    }
}
