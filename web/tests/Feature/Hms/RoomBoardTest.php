<?php

namespace Tests\Feature\Hms;

use App\Actions\Rooms\RoomWorkflow;
use App\Enums\CleaningTaskStatus;
use App\Enums\RoomStatus;
use App\Enums\StatusEvent;
use App\Models\CleaningTask;
use App\Models\Floor;
use App\Models\ProblemReport;
use App\Models\Room;
use App\Models\Shift;
use App\Models\StaffRequest;
use App\Models\StatusRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoomBoardTest extends TestCase
{
    use RefreshDatabase;

    private User $fo;

    private User $supervisor;

    private User $housekeeper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fo = User::factory()->frontOffice()->create(['name' => 'Maria Santos']);
        $this->supervisor = User::factory()->supervisor()->create();
        $this->housekeeper = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Ana Reyes']);
    }

    public function test_front_office_sees_floors_top_first_with_cards_and_counts(): void
    {
        $ground = Floor::factory()->create(['name' => 'Ground', 'sort_order' => 1]);
        $top = Floor::factory()->create(['name' => 'Top', 'sort_order' => 2]);
        Room::factory()->for($ground)->create(['number' => '101', 'status' => RoomStatus::Ready]);
        Room::factory()->for($ground)->create(['number' => '102', 'status' => RoomStatus::Dirty, 'is_urgent' => true]);
        $cleaning = Room::factory()->for($top)->create([
            'number' => '201',
            'status' => RoomStatus::Cleaning,
            'current_housekeeper_id' => $this->housekeeper->id,
            'eta_at' => now()->addMinutes(25),
        ]);
        ProblemReport::factory()->create(['room_id' => $cleaning->id]);

        $this->actingAs($this->fo)
            ->post(route('rooms.occupied', Room::query()->where('number', '101')->first()), ['expected_status' => 'ready']);

        $this->actingAs($this->fo)
            ->get(route('rooms.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('rooms/index')
                ->has('floors', 2)
                ->where('floors.0.name', 'Top')
                ->where('floors.1.name', 'Ground')
                ->has('floors.0.rooms.0', fn (Assert $room) => $room
                    ->where('number', '201')
                    ->where('status', 'cleaning')
                    ->where('housekeeper', 'Ana Reyes')
                    ->where('hasOpenProblem', true)
                    ->where('isUrgent', false)
                    ->whereType('etaAt', 'string')
                    ->etc())
                ->where('floors.1.rooms.0.lastChange.by', 'Maria Santos')
                ->where('floors.1.rooms.0.status', 'occupied')
                ->where('floors.1.rooms.1.isUrgent', true)
                ->where('counts', fn ($counts) => collect($counts)->sum() === 3
                    && $counts['occupied'] === 1 && $counts['dirty'] === 1 && $counts['cleaning'] === 1 && $counts['ready'] === 0)
                ->where('urgentCount', 1)
                ->missing('selectedRoom'));
    }

    public function test_status_filter_returns_only_matching_rooms(): void
    {
        $floor = Floor::factory()->create();
        Room::factory()->for($floor)->create(['status' => RoomStatus::Dirty]);
        Room::factory()->for($floor)->create(['status' => RoomStatus::Dirty]);
        Room::factory()->for($floor)->create(['status' => RoomStatus::Ready]);

        $this->actingAs($this->fo)
            ->get(route('rooms.index', ['status' => 'dirty']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.status', 'dirty')
                ->has('floors', 1)
                ->has('floors.0.rooms', 2)
                ->where('floors.0.rooms', fn ($rooms) => collect($rooms)->every(fn ($room) => $room['status'] === 'dirty'))
                ->where('counts.ready', 1));
    }

    public function test_supervisor_assignable_housekeepers_skip_off_shift_and_other_on_shift_teams(): void
    {
        $other = User::factory()->supervisor()->create();
        $offShiftSupervisor = User::factory()->supervisor()->create();
        $otherTeam = User::factory()->housekeeper($other)->create(['name' => 'Ben Torres']);
        $offShift = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Cara Lim']);
        $uncovered = User::factory()->housekeeper($offShiftSupervisor)->create(['name' => 'Dina Cruz']);

        foreach ([$this->supervisor, $other, $this->housekeeper, $otherTeam, $uncovered] as $worker) {
            Shift::factory()->create(['user_id' => $worker->id]);
        }

        $this->actingAs($this->supervisor)
            ->get(route('rooms.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('assignableHousekeepers', [
                    ['id' => $this->housekeeper->id, 'name' => 'Ana Reyes'],
                    ['id' => $uncovered->id, 'name' => 'Dina Cruz'],
                ]));
    }

    public function test_selected_room_loads_by_partial_reload_with_role_flags(): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::Ready]);

        $this->actingAs($this->fo)
            ->get(route('rooms.index', ['room' => $room->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->missing('selectedRoom')
                ->reloadOnly('selectedRoom', fn (Assert $reload) => $reload
                    ->where('selectedRoom.id', $room->id)
                    ->where('selectedRoom.can.occupy', true)
                    ->where('selectedRoom.can.checkOut', false)
                    ->has('selectedRoom.records')
                    ->has('selectedRoom.openProblems')
                    ->has('selectedRoom.openRequests')
                    ->where('selectedRoom.openTask', null)));

        $this->actingAs($this->supervisor)
            ->get(route('rooms.index', ['room' => $room->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->reloadOnly('selectedRoom', fn (Assert $reload) => $reload
                    ->where('selectedRoom.can.occupy', false)
                    ->where('selectedRoom.can.outOfOrder', true)
                    ->where('selectedRoom.can.clearOutOfOrder', false)));
    }

    public function test_selected_room_carries_task_problems_requests_and_on_behalf_flag(): void
    {
        Shift::factory()->create(['user_id' => $this->housekeeper->id]);
        $room = Room::factory()->create(['status' => RoomStatus::Inspection, 'current_housekeeper_id' => $this->housekeeper->id]);
        $task = CleaningTask::factory()->for($room)->create(['status' => CleaningTaskStatus::Inspection, 'housekeeper_id' => $this->housekeeper->id]);
        $report = ProblemReport::factory()->create(['room_id' => $room->id, 'description' => 'Broken lamp']);
        $report->photos()->create(['path' => "problem-reports/{$report->id}/lamp.jpg", 'original_name' => 'lamp.jpg']);
        ProblemReport::factory()->resolved()->create(['room_id' => $room->id]);
        StaffRequest::factory()->create(['room_id' => $room->id, 'message' => 'Extra towels']);

        $this->actingAs($this->supervisor)
            ->get(route('rooms.index', ['room' => $room->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->reloadOnly('selectedRoom', fn (Assert $reload) => $reload
                    ->where('selectedRoom.openTask.id', $task->id)
                    ->where('selectedRoom.openTask.housekeeper.name', 'Ana Reyes')
                    ->has('selectedRoom.openProblems', 1)
                    ->where('selectedRoom.openProblems.0.description', 'Broken lamp')
                    ->where('selectedRoom.openProblems.0.photos.0.url', fn (string $url) => str_starts_with($url, '/problem-photos/'))
                    ->where('selectedRoom.openRequests.0.message', 'Extra towels')
                    ->where('selectedRoom.can.approve', true)
                    ->where('selectedRoom.can.sendBack', true)
                    ->where('selectedRoom.can.onBehalf', true)));

        $this->actingAs($this->fo)
            ->get(route('rooms.index', ['room' => $room->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->reloadOnly('selectedRoom', fn (Assert $reload) => $reload
                    ->where('selectedRoom.can.approve', true)
                    ->where('selectedRoom.can.onBehalf', false)));
    }

    public function test_raising_and_clearing_urgent_keeps_the_dirty_time_but_stays_in_the_record(): void
    {
        $colleague = User::factory()->frontOffice()->create();
        $room = Room::factory()->create(['status' => RoomStatus::Occupied]);

        $this->travelTo(now()->startOfMinute());
        $dirtySince = now()->toIso8601String();
        $this->actingAs($this->fo)->post(route('rooms.checked-out', $room), ['expected_status' => 'occupied'])->assertSessionHasNoErrors();

        $this->travel(50)->minutes();
        $this->actingAs($colleague)->post(route('rooms.urgent', $room), ['expected_status' => 'dirty', 'urgent' => true]);
        $this->assertDirtySince($room, $dirtySince, urgent: true);

        $this->travel(5)->minutes();
        $this->actingAs($colleague)->post(route('rooms.urgent', $room), ['expected_status' => 'dirty', 'urgent' => false]);
        $this->assertDirtySince($room, $dirtySince, urgent: false);

        $this->actingAs($this->fo)
            ->get(route('rooms.index', ['room' => $room->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->reloadOnly('selectedRoom', fn (Assert $reload) => $reload
                    ->where('selectedRoom.lastChange', ['by' => 'Maria Santos', 'at' => $dirtySince])
                    ->has('selectedRoom.records', 3)
                    ->where('selectedRoom.records.0.event', 'Urgent request cleared')
                    ->where('selectedRoom.records.1.event', 'Urgent request raised')));
    }

    private function assertDirtySince(Room $room, string $at, bool $urgent): void
    {
        $this->assertSame($urgent, $room->fresh()->is_urgent);
        $this->actingAs($this->fo)
            ->get(route('housekeeping.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('unassigned.0.lastChange', ['by' => 'Maria Santos', 'at' => $at]));
    }

    #[DataProvider('eventsThatKeepTheAge')]
    public function test_the_inspection_time_ignores_later_urgent_and_eta_events(StatusEvent $event): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::Inspection, 'current_housekeeper_id' => $this->housekeeper->id]);
        CleaningTask::factory()->for($room)->create(['status' => CleaningTaskStatus::Inspection, 'housekeeper_id' => $this->housekeeper->id]);
        $this->travelTo(now()->startOfMinute());
        $finishedAt = now()->toIso8601String();
        StatusRecord::factory()->for($room)->create(['user_id' => $this->housekeeper->id, 'event' => StatusEvent::Finished]);
        $this->travel(20)->minutes();
        StatusRecord::factory()->for($room)->create(['user_id' => $this->fo->id, 'event' => $event]);

        $this->actingAs($this->fo)
            ->get(route('inspections.index', ['all' => 1]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('rooms.0.lastChange', ['by' => 'Ana Reyes', 'at' => $finishedAt]));
    }

    /**
     * @return array<string, array{StatusEvent}>
     */
    public static function eventsThatKeepTheAge(): array
    {
        return [
            'urgent raised' => [StatusEvent::UrgentRaised],
            'urgent cleared' => [StatusEvent::UrgentCleared],
            'eta set' => [StatusEvent::EtaSet],
        ];
    }

    public function test_reassigning_updates_the_last_change_and_urgent_records_alone_leave_it_empty(): void
    {
        $reassigned = Room::factory()->create(['number' => '101', 'status' => RoomStatus::Dirty]);
        $onlyUrgent = Room::factory()->for($reassigned->floor)->create(['number' => '102', 'status' => RoomStatus::Dirty]);
        $second = User::factory()->housekeeper($this->supervisor)->create();
        $workflow = app(RoomWorkflow::class);

        $this->travelTo(now()->startOfMinute());
        $task = $workflow->assign($reassigned, $this->housekeeper, $this->fo);
        $this->travel(15)->minutes();
        $workflow->assign($task->room, $second, $this->supervisor);
        $workflow->raiseUrgent($onlyUrgent, $this->fo);

        $this->actingAs($this->fo)
            ->get(route('rooms.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('floors.0.rooms.0.lastChange', ['by' => $this->supervisor->name, 'at' => now()->toIso8601String()])
                ->where('floors.0.rooms.1.lastChange', null));
    }
}
