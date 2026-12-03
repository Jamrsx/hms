<?php

namespace Tests\Feature\Hms;

use App\Actions\Rooms\RoomWorkflow;
use App\Actions\Shifts\ShiftManager;
use App\Enums\RoomStatus;
use App\Models\Device;
use App\Models\ProblemReport;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** The client's list: location tracking, more time, urgent details, problem types and record export. */
class ClientAdditionsTest extends TestCase
{
    use RefreshDatabase;

    private string $deviceToken = '';

    private string $token = '';

    /**
     * @param  array<string, mixed>  $data
     */
    private function api(string $method, string $route, array $data = [], mixed $params = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->json($method, route($route, $params), $data, ['X-Device-Token' => $this->deviceToken, 'Authorization' => "Bearer {$this->token}"]);
    }

    public function test_scans_show_where_housekeepers_are_and_they_can_ask_for_more_time(): void
    {
        $frontOffice = User::factory()->frontOffice()->create();
        $housekeeper = User::factory()->housekeeper()->create();
        $room = Room::factory()->create(['number' => '101']);
        $room->forceFill(['status' => RoomStatus::Dirty])->save();
        $task = app(RoomWorkflow::class)->assign($room, $housekeeper, $frontOffice);
        app(ShiftManager::class)->timeIn($housekeeper, $housekeeper);
        $task = app(RoomWorkflow::class)->start($task, now()->addMinutes(20), $housekeeper);

        $device = (new Device)->forceFill(['name' => 'Tablet 1', 'created_by' => $frontOffice->id]);
        $device->save();
        [, $this->deviceToken] = Device::activate($device->issueSetupCode());
        $this->token = $this->api('post', 'api.login', ['email' => $housekeeper->email, 'password' => 'password'])->json('token');

        // A scan is a check-in, even before anything else happens.
        $this->api('post', 'api.rooms.scan', ['code' => $room->qrPayload()])->assertOk();
        $this->assertDatabaseHas('location_pings', ['user_id' => $housekeeper->id, 'room_id' => $room->id, 'action' => 'scan']);

        // "Need more time" moves the promised time 15 minutes later.
        $before = $task->fresh()->eta_at;
        $this->api('post', 'api.tasks.extend', ['minutes' => 15], $task)->assertOk();
        $this->assertSame(15, (int) round($before->diffInMinutes($task->fresh()->eta_at)));

        $this->actingAs($frontOffice)->get(route('locations.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('locations/index')
                ->where('people.0.roomId', $room->id)
                ->where('people.0.stale', false)
                ->has('trail', 1));
    }

    public function test_urgent_reason_problem_types_and_record_export(): void
    {
        Storage::fake('public');
        $frontOffice = User::factory()->frontOffice()->create();
        $room = Room::factory()->create(['number' => '204']);
        $room->forceFill(['status' => RoomStatus::Dirty])->save();

        $this->actingAs($frontOffice)->post(route('rooms.urgent', $room), [
            'expected_status' => 'dirty',
            'urgent' => true,
            'note' => 'Guest waiting at the lobby',
            'needed_in' => 30,
        ])->assertSessionHasNoErrors();
        $room->refresh();
        $this->assertSame('Guest waiting at the lobby', $room->urgent_note);
        $this->assertTrue($room->urgent_until->between(now()->addMinutes(29), now()->addMinutes(31)));

        $this->post(route('problems.store'), [
            'room_id' => $room->id,
            'kind' => 'missing',
            'description' => 'Hair dryer is gone',
            'photos' => [UploadedFile::fake()->image('dryer.jpg')],
        ])->assertSessionHasNoErrors();
        $this->assertSame('missing', ProblemReport::query()->sole()->kind);
        $this->get(route('problems.index', ['kind' => 'missing']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('reports.data.0.kind_label', 'Missing item'));
        $this->get(route('problems.index', ['kind' => 'repair']))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('reports.data', 0));

        $csv = $this->get(route('records.export', ['room' => $room->id]))->assertOk()->streamedContent();
        $this->assertStringContainsString('Room,Event', $csv);
        $this->assertStringContainsString('204,"Urgent request raised"', $csv);
        $this->assertStringContainsString('Guest waiting at the lobby', $csv);
    }
}
