<?php

namespace Tests\Feature\Hms;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HmsInstallTest extends TestCase
{
    use RefreshDatabase;

    public function test_install_creates_first_front_office_account(): void
    {
        $this->artisan('hms:install', [
            '--name' => 'Maria',
            '--email' => 'maria@example.test',
            '--password' => 'Secret123!',
        ])->assertSuccessful();

        $user = User::where('email', 'maria@example.test')->firstOrFail();

        $this->assertSame(Role::FrontOffice, $user->role);
        $this->assertFalse($user->must_change_password);
        $this->assertTrue($user->is_active);
    }

    public function test_install_refuses_when_front_office_exists(): void
    {
        User::factory()->frontOffice()->create();

        $this->artisan('hms:install', [
            '--name' => 'Maria',
            '--email' => 'maria@example.test',
            '--password' => 'Secret123!',
        ])->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'maria@example.test']);
    }
}
