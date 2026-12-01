<?php

namespace Tests\Feature\Hms;

use App\Actions\Staff\DeactivateStaffAccount;
use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    private function device(string $name = 'Tablet 1'): Device
    {
        $device = (new Device)->forceFill([
            'name' => $name,
            'created_by' => User::factory()->frontOffice()->create()->id,
        ]);
        $device->save();

        return $device;
    }

    /**
     * @return array{0: Device, 1: string}
     */
    private function activeDevice(string $name = 'Tablet 1'): array
    {
        return Device::activate($this->device($name)->issueSetupCode());
    }

    private function login(User $user, string $deviceToken): TestResponse
    {
        return $this->api('post', 'api.login', $deviceToken, data: ['email' => $user->email, 'password' => 'password']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function api(string $method, string $route, string $deviceToken, ?string $token = null, array $data = []): TestResponse
    {
        // Each call is a separate request: forget who the last one logged in as.
        $this->app['auth']->forgetGuards();

        return $this->json($method, route($route), $data, array_filter([
            'X-Device-Token' => $deviceToken,
            'Authorization' => $token ? "Bearer {$token}" : null,
        ]));
    }

    public function test_front_office_adds_a_device_and_its_code_works_once(): void
    {
        $this->actingAs(User::factory()->frontOffice()->create())
            ->post(route('setup.devices.store'), ['name' => 'Tablet 1'])
            ->assertRedirect();

        $device = Device::query()->sole();
        $code = $device->issueSetupCode();

        $token = $this->postJson(route('api.device.setup'), ['code' => substr($code, 0, 4).' '.substr($code, 4)])
            ->assertOk()
            ->assertJsonPath('device_name', 'Tablet 1')
            ->json('device_token');

        $this->assertTrue(Device::findByToken($token)->is($device));
        $this->assertDatabaseMissing('devices', ['token_hash' => $token]);
        $this->postJson(route('api.device.setup'), ['code' => $code])->assertJsonValidationErrors('code');
    }

    public function test_an_expired_code_is_refused(): void
    {
        $code = $this->device()->issueSetupCode();
        $this->travel(Device::CODE_MINUTES + 1)->minutes();

        $this->postJson(route('api.device.setup'), ['code' => $code])->assertJsonValidationErrors('code');
    }

    public function test_supervisors_cannot_manage_devices(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $this->get(route('setup.devices.index'))->assertForbidden();
        $this->post(route('setup.devices.store'), ['name' => 'Tablet 1'])->assertForbidden();
    }

    public function test_only_an_approved_device_can_log_in(): void
    {
        $housekeeper = User::factory()->housekeeper()->create();

        $this->login($housekeeper, 'made-up-token')->assertForbidden()->assertJsonPath('code', 'device_not_allowed');
    }

    public function test_only_active_housekeepers_can_log_in(): void
    {
        [, $device] = $this->activeDevice();

        $this->login(User::factory()->supervisor()->create(), $device)->assertJsonValidationErrors('email');
        $this->login(User::factory()->housekeeper()->inactive()->create(), $device)->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_a_temporary_password_must_be_changed_before_timing_in(): void
    {
        [, $device] = $this->activeDevice();
        $housekeeper = User::factory()->housekeeper()->create(['must_change_password' => true]);
        $token = $this->login($housekeeper, $device)->assertOk()->json('token');

        $this->api('post', 'api.shift.time-in', $device, $token)
            ->assertForbidden()
            ->assertJsonPath('code', 'password_change_required');

        $new = ['password' => 'New-Room-Key-77', 'password_confirmation' => 'New-Room-Key-77'];
        $this->api('post', 'api.password', $device, $token, $new)
            ->assertOk()
            ->assertJsonPath('user.must_change_password', false);
        $this->api('post', 'api.password', $device, $token, $new)->assertForbidden();
        $this->api('post', 'api.shift.time-in', $device, $token)->assertOk();
    }

    public function test_time_in_and_out_record_the_device_and_timing_out_logs_out(): void
    {
        [$tablet, $device] = $this->activeDevice();
        $housekeeper = User::factory()->housekeeper()->create();
        $token = $this->login($housekeeper, $device)->json('token');

        $this->api('post', 'api.shift.time-in', $device, $token)->assertOk();
        $this->api('post', 'api.shift.time-in', $device, $token)->assertJsonValidationErrors('shift');
        $this->assertNotNull($this->api('get', 'api.me', $device, $token)->json('timed_in_at'));
        $this->api('post', 'api.shift.time-out', $device, $token)->assertOk();

        $this->assertDatabaseHas('shifts', [
            'user_id' => $housekeeper->id,
            'timed_in_device_id' => $tablet->id,
            'timed_out_device_id' => $tablet->id,
        ]);
        $this->api('get', 'api.me', $device, $token)->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->actingAs(User::factory()->frontOffice()->create())
            ->get(route('attendance.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('shifts.data.0.timed_in_device', 'Tablet 1'));
    }

    public function test_a_login_only_works_on_its_own_device(): void
    {
        [, $first] = $this->activeDevice('Tablet 1');
        [, $second] = $this->activeDevice('Tablet 2');
        $token = $this->login(User::factory()->housekeeper()->create(), $first)->json('token');

        $this->api('get', 'api.me', $second, $token)->assertUnauthorized();
        $this->api('get', 'api.me', $first, $token)->assertUnauthorized();
    }

    public function test_blocking_a_device_logs_it_out(): void
    {
        [$tablet, $device] = $this->activeDevice();
        $token = $this->login(User::factory()->housekeeper()->create(), $device)->json('token');

        $this->app['auth']->forgetGuards();
        $this->actingAs(User::factory()->frontOffice()->create())
            ->post(route('setup.devices.block', $tablet))
            ->assertRedirect();

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->api('get', 'api.me', $device, $token)->assertForbidden()->assertJsonPath('code', 'device_not_allowed');
    }

    public function test_deactivating_a_housekeeper_logs_them_out_of_the_app(): void
    {
        [, $device] = $this->activeDevice();
        $housekeeper = User::factory()->housekeeper()->create();
        $token = $this->login($housekeeper, $device)->json('token');

        app(DeactivateStaffAccount::class)->handle($housekeeper->supervisor, $housekeeper);

        $this->api('get', 'api.me', $device, $token)->assertUnauthorized();
    }
}
