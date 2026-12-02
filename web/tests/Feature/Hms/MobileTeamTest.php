<?php

namespace Tests\Feature\Hms;

use App\Models\Device;
use App\Models\ProblemReport;
use App\Models\Room;
use App\Models\StaffRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MobileTeamTest extends TestCase
{
    use RefreshDatabase;

    private string $deviceToken;

    private string $token = '';

    /**
     * @param  array<string, mixed>  $data
     */
    private function api(string $method, string $route, array $data = [], mixed $params = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->json($method, route($route, $params), $data, ['X-Device-Token' => $this->deviceToken, 'Authorization' => "Bearer {$this->token}"]);
    }

    public function test_problems_and_two_way_requests_from_the_app(): void
    {
        Storage::fake('public');
        $frontOffice = User::factory()->frontOffice()->create();
        $housekeeper = User::factory()->housekeeper()->create();
        $room = Room::factory()->create(['number' => '101']);

        $device = (new Device)->forceFill(['name' => 'Tablet 1', 'created_by' => $frontOffice->id]);
        $device->save();
        [, $this->deviceToken] = Device::activate($device->issueSetupCode());
        $this->token = $this->api('post', 'api.login', ['email' => $housekeeper->email, 'password' => 'password'])->json('token');

        // A problem report with a photo reaches Front Office.
        $this->api('post', 'api.problems.store', [
            'room_id' => $room->id,
            'description' => 'Broken lamp',
            'photos' => [UploadedFile::fake()->image('lamp.jpg')],
        ])->assertOk();
        $this->assertSame(1, ProblemReport::query()->sole()->photos()->count());
        $this->assertSame(1, $frontOffice->notifications()->count());

        // Front Office sends a request to the housekeeper by name; it shows in the app to confirm.
        $this->actingAs($frontOffice)->post(route('requests.store'), [
            'to_side' => 'housekeeping',
            'to_user_id' => $housekeeper->id,
            'message' => 'Extra towels to 101',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $sent = StaffRequest::query()->sole();

        $this->api('get', 'api.poll')
            ->assertOk()
            ->assertJsonPath('requests.0.incoming', true)
            ->assertJsonPath('requests.0.can_confirm', true);
        $this->api('post', 'api.requests.confirm', [], $sent)->assertOk()->assertJsonPath('requests.0.status', 'confirmed');
        $this->api('post', 'api.requests.complete', [], $sent)->assertOk()->assertJsonPath('requests.0.status', 'done');

        // The housekeeper asks Front Office for something.
        $this->api('post', 'api.requests.store', ['to_side' => 'front_office', 'message' => 'Guest wants late checkout'])
            ->assertOk()
            ->assertJsonPath('requests.0.incoming', false)
            ->assertJsonPath('requests.0.to', 'Front Office');
    }
}
