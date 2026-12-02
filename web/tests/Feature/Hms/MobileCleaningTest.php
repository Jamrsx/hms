<?php

namespace Tests\Feature\Hms;

use App\Actions\Rooms\RoomWorkflow;
use App\Actions\Shifts\ShiftManager;
use App\Enums\RoomStatus;
use App\Models\CleaningPhoto;
use App\Models\Device;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class MobileCleaningTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $data
     */
    private function api(string $method, string $route, array $data = [], mixed $params = []): TestResponse
    {
        return $this->json($method, route($route, $params), $data, ['X-Device-Token' => $this->deviceToken, 'Authorization' => "Bearer {$this->token}"]);
    }

    private string $deviceToken;

    private string $token = '';

    public function test_a_housekeeper_cleans_only_their_room_with_photos_and_the_same_scan(): void
    {
        Storage::fake('local');
        $frontOffice = User::factory()->frontOffice()->create();
        $housekeeper = User::factory()->housekeeper()->create();

        $device = (new Device)->forceFill(['name' => 'Tablet 1', 'created_by' => $frontOffice->id]);
        $device->save();
        [, $this->deviceToken] = Device::activate($device->issueSetupCode());

        $mine = Room::factory()->create(['number' => '101']);
        $other = Room::factory()->create(['number' => '102']);
        $mine->forceFill(['status' => RoomStatus::Dirty])->save();
        $task = app(RoomWorkflow::class)->assign($mine, $housekeeper, $frontOffice);
        app(ShiftManager::class)->timeIn($housekeeper, $housekeeper);

        $this->token = $this->api('post', 'api.login', ['email' => $housekeeper->email, 'password' => 'password'])->json('token');
        $photo = fn () => ['kind' => 'before', 'area' => 'Bed', 'photo' => UploadedFile::fake()->image('room.jpg')];

        $this->api('get', 'api.rooms.index')->assertOk()->assertJsonPath('tasks.0.room.number', '101');
        $this->api('post', 'api.rooms.scan', ['code' => $other->qrPayload()])
            ->assertJsonValidationErrors(['code' => "This is Room 102. You're assigned to Room 101."]);
        $this->api('post', 'api.rooms.scan', ['code' => $mine->qrPayload()])->assertOk()->assertJsonPath('task.id', $task->id);

        $this->api('post', 'api.tasks.start', ['code' => $mine->qrPayload(), 'eta_minutes' => 30], $task)
            ->assertJsonValidationErrors('photo');
        $this->api('post', 'api.tasks.photos', $photo(), $task)->assertOk()->assertJsonPath('task.photos.before', 1)->assertJsonPath('task.photos.before_areas.0', 'Bed')->assertJsonPath('task.areas.1', 'Bed');
        $this->api('post', 'api.tasks.start', ['code' => $mine->qrPayload(), 'eta_minutes' => 30], $task)
            ->assertOk()->assertJsonPath('task.status', 'cleaning');

        $this->api('post', 'api.tasks.finish', ['code' => $mine->qrPayload()], $task)->assertJsonValidationErrors('photo');
        $this->api('post', 'api.tasks.photos', ['kind' => 'after'] + $photo(), $task)->assertOk();
        $this->api('post', 'api.tasks.finish', ['code' => $other->qrPayload()], $task)->assertJsonValidationErrors('code');
        $this->api('post', 'api.tasks.finish', ['code' => $mine->qrPayload()], $task)
            ->assertOk()->assertJsonPath('task.status', 'inspection');

        $this->assertSame(RoomStatus::Inspection, $mine->fresh()->status);
        $this->assertCount(2, Storage::disk('local')->allFiles("cleaning/{$task->id}"));

        $this->actingAs($frontOffice)->get(route('setup.rooms.qr-codes'))->assertOk()->assertSee('Room 101');

        // The reviewer sees the Bed photos side by side and can open them; a housekeeper can't.
        $this->get(route('inspections.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rooms.0.review.areas.0.area', 'Bed')
            ->has('rooms.0.review.areas.0.before', 1)
            ->has('rooms.0.review.areas.0.after', 1));
        $photo = CleaningPhoto::query()->firstOrFail();
        $this->get(route('cleaning-photos.show', $photo))->assertOk();
        $this->actingAs($housekeeper)->get(route('cleaning-photos.show', $photo))->assertRedirect();

        // After 30 days the photos and their files are gone.
        $this->travel(31)->days();
        $this->artisan('hms:prune-cleaning-photos')->assertSuccessful();
        $this->assertDatabaseCount('cleaning_photos', 0);
        $this->assertSame([], Storage::disk('local')->allFiles("cleaning/{$task->id}"));
    }
}
