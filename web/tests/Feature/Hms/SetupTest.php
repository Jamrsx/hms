<?php

namespace Tests\Feature\Hms;

use App\Enums\RoomStatus;
use App\Models\Category;
use App\Models\Floor;
use App\Models\HotelSetting;
use App\Models\Room;
use App\Models\StatusRecord;
use App\Models\User;
use Database\Seeders\HmsDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SetupTest extends TestCase
{
    use RefreshDatabase;

    private function fo(): User
    {
        return User::factory()->frontOffice()->create();
    }

    public function test_front_office_can_create_floor(): void
    {
        $this->actingAs($this->fo())
            ->post(route('setup.floors.store'), ['name' => '2nd floor', 'sort_order' => 2])
            ->assertRedirect();

        $this->assertDatabaseHas('floors', ['name' => '2nd floor', 'sort_order' => 2]);
    }

    public function test_front_office_can_create_category(): void
    {
        $this->actingAs($this->fo())
            ->post(route('setup.categories.store'), [
                'name' => 'Deluxe',
                'bed_type' => 'King',
                'max_guests' => 3,
                'description' => 'Larger room',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('categories', ['name' => 'Deluxe', 'bed_type' => 'King', 'max_guests' => 3]);
    }

    public function test_front_office_can_create_room_and_status_defaults_to_ready(): void
    {
        $floor = Floor::factory()->create();
        $category = Category::factory()->create();

        $this->actingAs($this->fo())
            ->post(route('setup.rooms.store'), [
                'number' => '101',
                'floor_id' => $floor->id,
                'category_id' => $category->id,
            ])
            ->assertRedirect();

        $room = Room::where('number', '101')->firstOrFail();
        $this->assertSame(RoomStatus::Ready, $room->status);
        $this->assertFalse($room->is_urgent);
    }

    public function test_room_number_must_be_unique(): void
    {
        $room = Room::factory()->create(['number' => '101']);

        $this->actingAs($this->fo())
            ->post(route('setup.rooms.store'), [
                'number' => '101',
                'floor_id' => $room->floor_id,
                'category_id' => $room->category_id,
            ])
            ->assertSessionHasErrors('number');

        $this->assertDatabaseCount('rooms', 1);
    }

    public function test_room_can_be_updated_and_keeps_its_own_number(): void
    {
        $room = Room::factory()->create(['number' => '101']);
        $other = Floor::factory()->create();

        $this->actingAs($this->fo())
            ->put(route('setup.rooms.update', $room), [
                'number' => '101',
                'floor_id' => $other->id,
                'category_id' => $room->category_id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame($other->id, $room->fresh()->floor_id);
    }

    public function test_supervisor_gets_403_on_room_store(): void
    {
        $this->actingAs(User::factory()->supervisor()->create())
            ->post(route('setup.rooms.store'), [
                'number' => '999',
                'floor_id' => Floor::factory()->create()->id,
                'category_id' => Category::factory()->create()->id,
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('rooms', ['number' => '999']);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('setup.rooms.index'))->assertRedirect(route('login'));
    }

    public function test_floor_with_rooms_cannot_be_deleted(): void
    {
        $room = Room::factory()->create();

        $this->actingAs($this->fo())
            ->delete(route('setup.floors.destroy', $room->floor))
            ->assertSessionHasErrors('name');

        $this->assertDatabaseHas('floors', ['id' => $room->floor_id]);
    }

    public function test_empty_floor_can_be_deleted(): void
    {
        $floor = Floor::factory()->create();

        $this->actingAs($this->fo())->delete(route('setup.floors.destroy', $floor))->assertRedirect();

        $this->assertDatabaseMissing('floors', ['id' => $floor->id]);
    }

    public function test_category_with_rooms_cannot_be_deleted(): void
    {
        $room = Room::factory()->create();

        $this->actingAs($this->fo())
            ->delete(route('setup.categories.destroy', $room->category))
            ->assertSessionHasErrors('name');

        $this->assertDatabaseHas('categories', ['id' => $room->category_id]);
    }

    public function test_room_without_history_can_be_deleted(): void
    {
        $room = Room::factory()->create(['status' => RoomStatus::Dirty]);

        $this->actingAs($this->fo())->delete(route('setup.rooms.destroy', $room))->assertRedirect();

        $this->assertDatabaseMissing('rooms', ['id' => $room->id]);
    }

    public function test_room_with_history_cannot_be_deleted(): void
    {
        $room = Room::factory()->create(['number' => '204']);
        StatusRecord::factory()->for($room)->create();

        $this->actingAs($this->fo())
            ->delete(route('setup.rooms.destroy', $room))
            ->assertSessionHasErrors(['number' => 'Room 204 has history; set it Out of order instead.']);

        $this->assertDatabaseHas('rooms', ['id' => $room->id]);
    }

    public function test_hotel_name_is_shared_in_inertia_props(): void
    {
        HotelSetting::current()->update(['name' => 'Test Hotel']);

        $this->actingAs($this->fo())
            ->get(route('setup.rooms.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('setup/rooms')
                ->where('hotel.name', 'Test Hotel'));
    }

    public function test_hotel_name_falls_back_to_the_neutral_name(): void
    {
        $this->actingAs($this->fo())
            ->get(route('setup.floors.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('hotel.name', 'Hotel Management'));
    }

    public function test_front_office_can_update_hotel_settings(): void
    {
        $user = $this->fo();

        $this->actingAs($user)->get(route('setup.hotel.edit'))->assertOk();

        $this->actingAs($user)
            ->put(route('setup.hotel.update'), ['name' => 'Seaview', 'address' => '1 Beach Rd'])
            ->assertRedirect();

        $this->assertSame('Seaview', HotelSetting::current()->name);
        $this->assertDatabaseCount('hotel_settings', 1);
    }

    public function test_supervisor_cannot_open_setup_pages(): void
    {
        $this->actingAs(User::factory()->supervisor()->create())
            ->get(route('setup.hotel.edit'))
            ->assertForbidden();
    }

    public function test_demo_seeder_creates_three_floors_of_eight_rooms_and_is_idempotent(): void
    {
        $this->app['env'] = 'local';
        config(['app.url' => 'http://localhost']);

        $this->seed(HmsDemoSeeder::class);
        $this->seed(HmsDemoSeeder::class);

        $this->assertDatabaseCount('floors', 3);
        $this->assertDatabaseCount('categories', 3);
        $this->assertDatabaseCount('rooms', 24);
    }
}
