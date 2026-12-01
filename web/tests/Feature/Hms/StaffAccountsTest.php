<?php

namespace Tests\Feature\Hms;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class StaffAccountsTest extends TestCase
{
    use RefreshDatabase;

    private function fo(): User
    {
        return User::factory()->frontOffice()->create();
    }

    public function test_front_office_creates_supervisor_with_forced_password_change(): void
    {
        $this->actingAs($this->fo())
            ->post(route('staff.store'), [
                'name' => 'Sam Supervisor',
                'email' => 'sam@example.com',
                'role' => 'supervisor',
                'password' => 'temporary-pass-123',
            ])
            ->assertRedirect();

        $user = User::where('email', 'sam@example.com')->firstOrFail();
        $this->assertSame(Role::Supervisor, $user->role);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->is_active);
        $this->assertNull($user->supervisor_id);
    }

    public function test_front_office_cannot_create_housekeeper(): void
    {
        $this->actingAs($this->fo())
            ->post(route('staff.store'), [
                'name' => 'Hana',
                'email' => 'hana@example.com',
                'role' => 'housekeeper',
                'password' => 'temporary-pass-123',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'hana@example.com']);
    }

    public function test_supervisor_creates_housekeeper_under_self(): void
    {
        $sup = User::factory()->supervisor()->create();

        $this->actingAs($sup)
            ->post(route('staff.store'), [
                'name' => 'Hana',
                'email' => 'hana@example.com',
                'role' => 'front_office',
                'password' => 'temporary-pass-123',
            ])
            ->assertRedirect();

        $user = User::where('email', 'hana@example.com')->firstOrFail();
        $this->assertSame(Role::Housekeeper, $user->role);
        $this->assertSame($sup->id, $user->supervisor_id);
        $this->assertTrue($user->must_change_password);
    }

    public function test_supervisor_cannot_deactivate_or_reset_another_supervisors_housekeeper(): void
    {
        $sup = User::factory()->supervisor()->create();
        $other = User::factory()->supervisor()->create();
        $hk = User::factory()->housekeeper($other)->create();

        $this->actingAs($sup)->post(route('staff.deactivate', $hk))->assertForbidden();
        $this->actingAs($sup)->post(route('staff.reset-password', $hk), ['password' => 'temporary-pass-123'])->assertForbidden();
        $this->assertTrue($hk->fresh()->is_active);
    }

    public function test_supervisor_index_lists_only_own_housekeepers(): void
    {
        $sup = User::factory()->supervisor()->create();
        $other = User::factory()->supervisor()->create();
        $mine = User::factory()->housekeeper($sup)->create();
        User::factory()->housekeeper($other)->create();

        $this->actingAs($sup)->get(route('staff.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('staff/index')
                ->has('staff', 1)
                ->where('staff.0.id', $mine->id));
    }

    public function test_housekeeper_cannot_open_staff_page(): void
    {
        $hk = User::factory()->housekeeper()->create();

        // Housekeepers have no web access at all: they are signed out and sent to login.
        $this->actingAs($hk)->get(route('staff.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_front_office_index_lists_staff_and_all_housekeepers(): void
    {
        $fo = $this->fo();
        $sup = User::factory()->supervisor()->create();
        User::factory()->housekeeper($sup)->create();

        $this->actingAs($fo)->get(route('staff.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('staff/index')
                ->has('staff', 2)
                ->has('housekeepers', 1)
                ->has('supervisors', 1));
    }

    public function test_deactivating_user_deletes_their_sessions(): void
    {
        $fo = $this->fo();
        $sup = User::factory()->supervisor()->create();
        DB::table('sessions')->insert([
            ['id' => 's1', 'user_id' => $sup->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 's2', 'user_id' => $fo->id, 'payload' => '', 'last_activity' => time()],
        ]);

        $this->actingAs($fo)->post(route('staff.deactivate', $sup))->assertRedirect();

        $sup->refresh();
        $this->assertFalse($sup->is_active);
        $this->assertNotNull($sup->deactivated_at);
        $this->assertDatabaseMissing('sessions', ['id' => 's1']);
        $this->assertDatabaseHas('sessions', ['id' => 's2']);
    }

    public function test_front_office_cannot_deactivate_self(): void
    {
        $fo = $this->fo();

        $this->actingAs($fo)->post(route('staff.deactivate', $fo))->assertForbidden();
        $this->assertTrue($fo->fresh()->is_active);
    }

    public function test_front_office_cannot_deactivate_housekeeper(): void
    {
        $hk = User::factory()->housekeeper()->create();

        $this->actingAs($this->fo())->post(route('staff.deactivate', $hk))->assertForbidden();
    }

    public function test_reactivate_clears_deactivation(): void
    {
        $sup = User::factory()->supervisor()->inactive()->create();

        $this->actingAs($this->fo())->post(route('staff.reactivate', $sup))->assertRedirect();

        $sup->refresh();
        $this->assertTrue($sup->is_active);
        $this->assertNull($sup->deactivated_at);
    }

    public function test_reset_password_sets_temporary_password_and_flag(): void
    {
        $sup = User::factory()->supervisor()->create();

        $this->actingAs($this->fo())
            ->post(route('staff.reset-password', $sup), ['password' => 'brand-new-temp-1'])
            ->assertRedirect();

        $sup->refresh();
        $this->assertTrue($sup->must_change_password);
        $this->assertTrue(password_verify('brand-new-temp-1', $sup->password));
    }

    public function test_front_office_moves_housekeepers_from_deactivated_supervisor(): void
    {
        $a = User::factory()->supervisor()->inactive()->create();
        $b = User::factory()->supervisor()->create();
        $h1 = User::factory()->housekeeper($a)->create();
        $h2 = User::factory()->housekeeper($a)->create();

        $this->actingAs($this->fo())
            ->post(route('staff.move'), ['housekeeper_ids' => [$h1->id, $h2->id], 'supervisor_id' => $b->id])
            ->assertRedirect();

        $this->assertSame($b->id, $h1->fresh()->supervisor_id);
        $this->assertSame($b->id, $h2->fresh()->supervisor_id);
    }

    public function test_move_requires_active_supervisor_target_and_front_office(): void
    {
        $a = User::factory()->supervisor()->create();
        $inactive = User::factory()->supervisor()->inactive()->create();
        $hk = User::factory()->housekeeper($a)->create();

        $this->actingAs($this->fo())
            ->post(route('staff.move'), ['housekeeper_ids' => [$hk->id], 'supervisor_id' => $inactive->id])
            ->assertSessionHasErrors('supervisor_id');

        $this->actingAs($a)
            ->post(route('staff.move'), ['housekeeper_ids' => [$hk->id], 'supervisor_id' => $a->id])
            ->assertForbidden();
    }

    public function test_update_changes_name_and_email(): void
    {
        $sup = User::factory()->supervisor()->create();

        $this->actingAs($this->fo())
            ->put(route('staff.update', $sup), ['name' => 'Renamed', 'email' => 'renamed@example.com'])
            ->assertRedirect();

        $this->assertDatabaseHas('users', ['id' => $sup->id, 'name' => 'Renamed', 'email' => 'renamed@example.com']);
    }
}
