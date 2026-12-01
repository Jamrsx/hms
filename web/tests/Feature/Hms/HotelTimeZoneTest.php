<?php

namespace Tests\Feature\Hms;

use App\Actions\Rooms\RoomWorkflow;
use App\Enums\CleaningTaskStatus;
use App\Enums\RoomStatus;
use App\Models\CleaningTask;
use App\Models\Room;
use App\Models\Shift;
use App\Models\StatusRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HotelTimeZoneTest extends TestCase
{
    use RefreshDatabase;

    private User $supervisor;

    private User $housekeeper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->supervisor = User::factory()->supervisor()->create();
        $this->housekeeper = User::factory()->housekeeper($this->supervisor)->create();
        Shift::factory()->create(['user_id' => $this->housekeeper->id]);
    }

    private function assignedTask(): CleaningTask
    {
        $room = Room::factory()->create([
            'status' => RoomStatus::Assigned,
            'current_housekeeper_id' => $this->housekeeper->id,
        ]);

        return CleaningTask::factory()->for($room)->create([
            'status' => CleaningTaskStatus::Assigned,
            'housekeeper_id' => $this->housekeeper->id,
        ]);
    }

    public function test_app_runs_on_the_hotel_time_zone(): void
    {
        $this->assertSame('Asia/Manila', config('app.timezone'));
        $this->assertSame('Asia/Manila', now()->timezoneName);
    }

    public function test_hotel_time_zone_is_shared_with_every_page(): void
    {
        $this->actingAs($this->supervisor)
            ->get(route('team.index'))
            ->assertInertia(fn (Assert $page) => $page->where('hotel.timezone', 'Asia/Manila'));
    }

    public function test_iso_z_eta_is_stored_as_the_same_instant_and_noted_in_hotel_time(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 10:00:00', 'UTC'));
        $task = $this->assignedTask();

        $this->actingAs($this->supervisor)
            ->post(route('tasks.start', $task), ['expected_status' => 'assigned', 'eta' => '2026-11-27T10:40:00.000Z'])
            ->assertSessionHasNoErrors();

        $expected = Carbon::parse('2026-11-27T10:40:00Z');
        $this->assertTrue($expected->equalTo($task->fresh()->eta_at));
        $this->assertTrue($expected->equalTo($task->room->fresh()->eta_at));

        // Stored wall-clock is hotel time (10:40 UTC = 18:40 in Manila).
        $this->assertSame('2026-11-27 18:40:00', DB::table('cleaning_tasks')->where('id', $task->id)->value('eta_at'));
        $this->assertSame('2026-11-27 18:40:00', DB::table('rooms')->where('id', $task->room_id)->value('eta_at'));
        $this->assertSame('ETA 18:40', StatusRecord::query()->where('room_id', $task->room_id)->latest('id')->value('note'));
    }

    public function test_iso_z_eta_update_is_stored_as_the_same_instant(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 10:00:00', 'UTC'));
        $task = $this->assignedTask();
        $workflow = app(RoomWorkflow::class);
        $workflow->start($task, Carbon::parse('2026-11-27T10:30:00Z'), $this->supervisor, $this->housekeeper);

        $this->actingAs($this->supervisor)
            ->post(route('tasks.eta', $task), ['expected_status' => 'cleaning', 'eta' => '2026-11-27T11:15:00Z'])
            ->assertSessionHasNoErrors();

        $expected = Carbon::parse('2026-11-27T11:15:00Z');
        $this->assertTrue($expected->equalTo($task->fresh()->eta_at));
        $this->assertTrue($expected->equalTo($task->room->fresh()->eta_at));
        $this->assertSame('ETA 19:15', StatusRecord::query()->where('room_id', $task->room_id)->latest('id')->value('note'));
    }

    public function test_workflow_converts_a_utc_eta_itself(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 10:00:00', 'UTC'));
        $task = $this->assignedTask();
        $eta = Carbon::parse('2026-11-27T10:30:00Z')->utc();

        app(RoomWorkflow::class)->start($task, $eta, $this->supervisor, $this->housekeeper);

        $this->assertTrue($eta->equalTo($task->fresh()->eta_at));
        $this->assertSame('2026-11-27 18:30:00', DB::table('cleaning_tasks')->where('id', $task->id)->value('eta_at'));
        $this->assertSame('ETA 18:30', StatusRecord::query()->where('room_id', $task->room_id)->latest('id')->value('note'));
    }

    public function test_eta_bounds_are_checked_as_instants_for_utc_input(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 10:00:00', 'UTC'));
        $task = $this->assignedTask();
        $start = fn (string $eta) => $this->actingAs($this->supervisor)
            ->post(route('tasks.start', $task), ['expected_status' => 'assigned', 'eta' => $eta]);

        $start('2026-11-27T10:02:00Z')->assertSessionHasErrors('eta');
        $start('2026-11-27T18:30:00Z')->assertSessionHasErrors('eta');
        $start('2026-11-27T10:06:00Z')->assertSessionHasNoErrors();
    }

    public function test_record_date_filter_uses_hotel_days(): void
    {
        $record = fn (string $utc) => StatusRecord::factory()->create(['created_at' => Carbon::parse($utc, 'UTC')->setTimezone(config('app.timezone'))]);
        // 2026-11-26 17:00 UTC = 2026-11-27 01:00 Manila; 2026-11-27 15:00 UTC = 23:00 Manila.
        $inside = $record('2026-11-26 17:00:00');
        $insideLate = $record('2026-11-27 15:00:00');
        $before = $record('2026-11-26 15:59:00');
        $after = $record('2026-11-27 16:01:00');

        $this->actingAs($this->supervisor)
            ->get(route('records.index', ['from' => '2026-11-27', 'to' => '2026-11-27']))
            ->assertInertia(fn (Assert $page) => $page->where(
                'records.data',
                fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect([$inside->id, $insideLate->id])->sort()->values()->all(),
            ));
    }
}
