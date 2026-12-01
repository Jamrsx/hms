<?php

namespace Tests\Feature\Hms;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ForcePasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    private function flaggedUser(): User
    {
        return User::factory()->frontOffice()->create(['must_change_password' => true]);
    }

    public function test_flagged_user_is_redirected_to_change_password(): void
    {
        $this->actingAs($this->flaggedUser())
            ->get('/dashboard')
            ->assertRedirect(route('password.change'));
    }

    public function test_flagged_user_cannot_perform_other_actions(): void
    {
        $this->actingAs($this->flaggedUser())
            ->patch(route('profile.update'), ['name' => 'X', 'email' => 'x@example.com'])
            ->assertRedirect(route('password.change'));
    }

    public function test_flagged_user_can_see_change_password_page_and_log_out(): void
    {
        $user = $this->flaggedUser();

        $this->actingAs($user)->get(route('password.change'))->assertOk();
        $this->actingAs($user)->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_unflagged_user_is_not_redirected(): void
    {
        $user = User::factory()->frontOffice()->create(['must_change_password' => false]);

        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    public function test_changing_password_clears_flag(): void
    {
        $user = $this->flaggedUser();

        $this->actingAs($user)
            ->put(route('password.change.update'), [
                'password' => 'N3w-Secure-Passw0rd!',
                'password_confirmation' => 'N3w-Secure-Passw0rd!',
            ])
            ->assertRedirect('/dashboard');

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('N3w-Secure-Passw0rd!', $user->password));
    }

    public function test_new_password_must_differ_from_current(): void
    {
        $user = $this->flaggedUser();

        $this->actingAs($user)
            ->from(route('password.change'))
            ->put(route('password.change.update'), [
                'password' => 'password',
                'password_confirmation' => 'password',
            ])
            ->assertSessionHasErrors('password');

        $this->assertTrue($user->fresh()->must_change_password);
    }
}
