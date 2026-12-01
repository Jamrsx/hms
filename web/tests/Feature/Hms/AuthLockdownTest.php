<?php

namespace Tests\Feature\Hms;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthLockdownTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_route_is_gone(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = User::factory()->frontOffice()->inactive()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors(['email' => "This account can't sign in to the web app."]);

        $this->assertGuest();
    }

    public function test_housekeeper_cannot_log_in_to_web(): void
    {
        $user = User::factory()->housekeeper()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors(['email' => "This account can't sign in to the web app."]);

        $this->assertGuest();
    }

    #[DataProvider('failedLogins')]
    public function test_a_failed_login_shows_the_same_message_whether_or_not_the_account_exists(string $email): void
    {
        User::factory()->frontOffice()->create(['email' => 'office@example.com']);
        User::factory()->housekeeper()->create(['email' => 'housekeeper@example.com']);

        $this->post(route('login.store'), [
            'email' => $email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors(['email' => 'Email or password is incorrect. Try again, or ask your supervisor or Front Office to reset it.']);

        $this->assertGuest();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function failedLogins(): array
    {
        return [
            'web account' => ['office@example.com'],
            'housekeeper account' => ['housekeeper@example.com'],
            'no account' => ['nobody@example.com'],
        ];
    }

    public function test_the_other_login_messages_still_come_from_the_framework(): void
    {
        $this->assertSame('The provided password is incorrect.', trans('auth.password'));
        $this->assertSame('Too many login attempts. Please try again in 30 seconds.', trans('auth.throttle', ['seconds' => 30]));
    }

    public function test_front_office_can_log_in(): void
    {
        $user = User::factory()->frontOffice()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
    }

    public function test_profile_cannot_be_deleted(): void
    {
        $user = User::factory()->frontOffice()->create();

        $response = $this->actingAs($user)->delete('/settings/profile', ['password' => 'password']);

        $this->assertContains($response->getStatusCode(), [404, 405]);
        $this->assertNotNull($user->fresh());
    }

    public function test_role_middleware_blocks_other_roles(): void
    {
        Route::middleware(['web', 'auth', 'role:front_office'])
            ->get('/_test/front-office-only', fn () => 'ok');

        $this->actingAs(User::factory()->supervisor()->create())
            ->get('/_test/front-office-only')
            ->assertForbidden();

        $this->actingAs(User::factory()->frontOffice()->create())
            ->get('/_test/front-office-only')
            ->assertOk();
    }

    public function test_deactivated_user_with_active_session_is_logged_out(): void
    {
        $user = User::factory()->frontOffice()->create();

        $this->actingAs($user);
        $user->forceFill(['is_active' => false])->save();

        $this->get('/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => "This account can't sign in to the web app."]);

        $this->assertGuest();
    }

    public function test_housekeeper_session_is_logged_out(): void
    {
        $this->actingAs(User::factory()->housekeeper()->create())
            ->get('/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => "This account can't sign in to the web app."]);

        $this->assertGuest();
    }
}
