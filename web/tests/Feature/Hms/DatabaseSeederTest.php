<?php

namespace Tests\Feature\Hms;

use App\Enums\Role;
use App\Models\Room;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'http://localhost:8000',
            'hms.front_office' => ['name' => null, 'email' => null, 'password' => null],
        ]);
    }

    private function seedAs(string $environment): void
    {
        $this->app['env'] = $environment;

        Artisan::call('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);
    }

    public function test_it_creates_nothing_outside_local(): void
    {
        foreach (['testing', 'staging', 'production'] as $environment) {
            $this->seedAs($environment);

            $this->assertSame(0, User::query()->count(), "users seeded in {$environment}");
            $this->assertSame(0, Room::query()->count(), "demo data seeded in {$environment}");
        }
    }

    public function test_local_gets_one_front_office_account_and_demo_rooms(): void
    {
        $this->seedAs('local');
        $this->seedAs('local');

        $this->assertSame(Role::FrontOffice, User::query()->sole()->role);
        $this->assertGreaterThan(0, Room::query()->count());
    }

    public function test_local_with_a_public_address_creates_nothing(): void
    {
        config(['app.url' => 'https://hotel.example.com']);
        $refused = false;

        try {
            $this->seedAs('local');
        } catch (RuntimeException) {
            $refused = true;
        }

        $this->assertTrue($refused);
        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Room::query()->count());
    }

    public function test_local_environment_on_a_public_address_gets_the_configured_account_but_no_demo_data(): void
    {
        config([
            'app.url' => 'https://hotel.example.com',
            'hms.front_office' => ['name' => null, 'email' => 'maria@example.com', 'password' => 'Lobby-Lantern-47!'],
        ]);

        $this->seedAs('local');

        $this->assertTrue(User::query()->sole()->must_change_password);
        $this->assertDatabaseCount('rooms', 0);
        $this->assertDatabaseCount('floors', 0);
        $this->assertDatabaseCount('hotel_settings', 0);
    }
}
