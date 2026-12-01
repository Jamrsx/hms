<?php

namespace Tests\Feature\Hms;

use App\Models\Room;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\RoomUrgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private function notify(User $user, int $count = 1): void
    {
        $room = Room::factory()->create();

        for ($i = 0; $i < $count; $i++) {
            $user->notify(new RoomUrgent($room, 'Front Office'));
        }
    }

    public function test_shared_unread_count_matches_unread_notifications(): void
    {
        $user = User::factory()->frontOffice()->create();
        $this->notify($user, 3);
        $user->notifications()->first()->markAsRead();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('notifications.unread', 2));
    }

    public function test_latest_notifications_are_only_loaded_on_request(): void
    {
        $user = User::factory()->frontOffice()->create();
        $this->notify($user, 2);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->missing('notifications.latest'));

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->reloadOnly('notifications', fn (AssertableInertia $reload) => $reload
                    ->has('notifications.latest', 2)
                    ->where('notifications.latest.0.data.kind', 'room_urgent')));
    }

    public function test_read_all_zeroes_unread_count(): void
    {
        $user = User::factory()->frontOffice()->create();
        $this->notify($user, 3);

        $this->actingAs($user)->post(route('notifications.read-all'))->assertRedirect();

        $this->assertSame(0, $user->unreadNotifications()->count());
        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('notifications.unread', 0));
    }

    public function test_marking_one_notification_read(): void
    {
        $user = User::factory()->frontOffice()->create();
        $this->notify($user, 2);
        $id = $user->notifications()->first()->id;

        $this->actingAs($user)->post(route('notifications.read', $id))->assertRedirect();

        $this->assertSame(1, $user->unreadNotifications()->count());
    }

    public function test_user_cannot_mark_another_users_notification_read(): void
    {
        $owner = User::factory()->frontOffice()->create();
        $other = User::factory()->frontOffice()->create();
        $this->notify($owner);
        $id = $owner->notifications()->first()->id;

        $this->actingAs($other)->post(route('notifications.read', $id))->assertNotFound();

        $this->assertSame(1, $owner->unreadNotifications()->count());
    }

    public function test_auth_user_exposes_role_and_duty_flag(): void
    {
        $supervisor = User::factory()->supervisor()->create();

        $this->actingAs($supervisor)->get(route('rooms.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('auth.user.role', 'supervisor')
                ->where('duty.onShift', false));

        Shift::factory()->create(['user_id' => $supervisor->id]);

        $this->actingAs($supervisor)->get(route('rooms.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('duty.onShift', true));

        $frontOffice = User::factory()->frontOffice()->create();
        Shift::factory()->create(['user_id' => $frontOffice->id]);

        $this->actingAs($frontOffice)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('duty.onShift', false));
    }
}
