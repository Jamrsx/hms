<?php

namespace Tests\Feature\Hms;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\FrontOfficeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FrontOfficeSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seeded_account_can_log_in(): void
    {
        $this->seed(FrontOfficeSeeder::class);

        $this->post(route('login.store'), ['email' => 'frontoffice@hms.test', 'password' => 'Password'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs(User::query()->sole());
        $this->assertSame(Role::FrontOffice, User::query()->sole()->role);
    }

    public function test_running_it_again_resets_the_password(): void
    {
        $this->seed(FrontOfficeSeeder::class);
        User::query()->sole()->forceFill(['password' => 'something-else'])->save();

        $this->seed(FrontOfficeSeeder::class);

        $this->assertTrue(password_verify('Password', User::query()->sole()->password));
    }
}
