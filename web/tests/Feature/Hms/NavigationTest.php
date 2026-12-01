<?php

namespace Tests\Feature\Hms;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_front_office_dashboard_shares_role_for_the_shell(): void
    {
        $fo = User::factory()->frontOffice()->create();

        $this->actingAs($fo)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('dashboard')
                ->where('auth.user.role', 'front_office')
                ->where('duty.onShift', false)
                ->has('hotel.name')
                ->has('notifications.unread'));
    }

    public function test_supervisor_shell_shares_duty_state(): void
    {
        $sup = User::factory()->supervisor()->create();

        $this->actingAs($sup)
            ->get(route('attendance.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('auth.user.role', 'supervisor')
                ->where('duty.onShift', false));
    }

    public function test_supervisor_cannot_open_setup(): void
    {
        $sup = User::factory()->supervisor()->create();

        $this->actingAs($sup)
            ->get(route('setup.rooms.index'))
            ->assertForbidden();
    }
}
