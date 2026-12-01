<?php

namespace Tests\Feature\Hms;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomeRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_sent_to_login(): void
    {
        $this->get(route('home'))->assertRedirect(route('login'));

        $this->followingRedirects()->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/login'));
    }

    public function test_front_office_is_sent_to_the_dashboard(): void
    {
        $this->actingAs(User::factory()->frontOffice()->create());

        $this->get(route('home'))->assertRedirect(route('dashboard'));

        $this->followingRedirects()->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('dashboard'));
    }

    public function test_supervisor_ends_up_on_the_team_board(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $this->get(route('home'))->assertRedirect(route('dashboard'));

        $this->followingRedirects()->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('team/index'));
    }

    public function test_user_with_a_temporary_password_ends_up_on_change_password(): void
    {
        $users = [
            User::factory()->frontOffice()->create(['must_change_password' => true]),
            User::factory()->supervisor()->create(['must_change_password' => true]),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)
                ->followingRedirects()
                ->get(route('home'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('auth/change-password'));
        }
    }

    public function test_blocked_session_ends_up_on_login(): void
    {
        $this->actingAs(User::factory()->frontOffice()->inactive()->create());

        $this->followingRedirects()->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/login'));

        $this->assertGuest();
    }
}
