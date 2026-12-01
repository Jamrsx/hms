<?php

namespace Tests\Feature\Hms;

use App\Enums\Role;
use App\Models\Room;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost:8000']);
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

        $this->seedAs('local');

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Room::query()->count());
    }
}
