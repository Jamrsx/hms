<?php

namespace Tests\Feature\Hms;

use App\Enums\RoomStatus;
use App\Models\Category;
use App\Models\Floor;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Adding a room straight from the rooms board.
 */
class AddRoomTest extends TestCase
{
    use RefreshDatabase;

    private function fo(): User
    {
        return User::factory()->frontOffice()->create();
    }

    public function test_front_office_adds_the_first_room_with_only_a_floor_and_a_number(): void
    {
        $this->actingAs($this->fo())
            ->from(route('rooms.index'))
            ->post(route('rooms.store'), ['floor' => '2nd floor', 'number' => '201', 'category' => ''])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('rooms.index'));

        $room = Room::query()->sole();
        $this->assertSame('201', $room->number);
        $this->assertSame('2nd floor', $room->floor->name);
        $this->assertNull($room->category_id);
        $this->assertSame(RoomStatus::Ready, $room->status);
    }

    public function test_existing_floor_is_reused_whatever_the_letter_case(): void
    {
        $floor = Floor::factory()->create(['name' => '2nd Floor', 'sort_order' => 7]);

        $this->actingAs($this->fo())
            ->post(route('rooms.store'), ['floor' => ' 2nd floor ', 'number' => '201'])
            ->assertSessionHasNoErrors();

        $this->assertSame($floor->id, Room::query()->sole()->floor_id);
        $this->assertSame(7, Floor::query()->sole()->sort_order);
    }

    #[DataProvider('floorOrders')]
    public function test_new_floor_takes_its_order_from_its_name(string $name, int $order): void
    {
        $this->actingAs($this->fo())
            ->post(route('rooms.store'), ['floor' => $name, 'number' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame($order, Floor::query()->sole()->sort_order);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function floorOrders(): array
    {
        return [
            'plain number' => ['2', 2],
            'number in the name' => ['Floor 12', 12],
            'no number' => ['Ground', 0],
            'above the highest order' => ['99999999999999999999', 1000],
        ];
    }

    public function test_room_can_be_added_with_a_category(): void
    {
        $category = Category::factory()->create();

        $this->actingAs($this->fo())
            ->post(route('rooms.store'), ['floor' => '1', 'number' => '101', 'category' => $category->name])
            ->assertSessionHasNoErrors();

        $this->assertSame($category->id, Room::query()->sole()->category_id);
    }

    public function test_new_category_is_created_with_the_room(): void
    {
        $this->actingAs($this->fo())
            ->post(route('rooms.store'), ['floor' => '1', 'number' => '101', 'category' => 'Deluxe'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Deluxe', Room::query()->sole()->category?->name);
    }

    public function test_duplicate_number_is_rejected_without_creating_the_floor(): void
    {
        Room::factory()->create(['number' => '101']);

        $this->actingAs($this->fo())
            ->post(route('rooms.store'), ['floor' => 'Brand new', 'number' => '101'])
            ->assertSessionHasErrors('number');

        $this->assertDatabaseCount('rooms', 1);
        $this->assertDatabaseMissing('floors', ['name' => 'Brand new']);
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected(array $change, string $field): void
    {
        $this->actingAs($this->fo())
            ->post(route('rooms.store'), $change + ['floor' => '1', 'number' => '101'])
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('rooms', 0);
        $this->assertDatabaseCount('floors', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'blank floor' => [['floor' => ' '], 'floor'],
            'long floor' => [['floor' => str_repeat('a', 101)], 'floor'],
            'blank number' => [['number' => ' '], 'number'],
            'long number' => [['number' => str_repeat('1', 21)], 'number'],
            'long category' => [['category' => str_repeat('a', 101)], 'category'],
        ];
    }

    public function test_supervisor_cannot_add_a_room(): void
    {
        $this->actingAs(User::factory()->supervisor()->create())
            ->post(route('rooms.store'), ['floor' => '1', 'number' => '101'])
            ->assertForbidden();

        $this->assertDatabaseCount('rooms', 0);
        $this->assertDatabaseCount('floors', 0);
    }

    public function test_room_without_a_category_shows_on_the_board_and_in_its_panel(): void
    {
        $room = Room::factory()->create(['category_id' => null]);

        $this->actingAs($this->fo())
            ->get(route('rooms.index', ['room' => $room->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('floors.0.rooms.0.category', null)
                ->reloadOnly('selectedRoom', fn (Assert $reload) => $reload
                    ->where('selectedRoom.id', $room->id)
                    ->where('selectedRoom.category', null)
                    ->etc())
                ->etc());
    }

    public function test_room_without_a_category_can_be_listed_and_edited_in_setup(): void
    {
        $room = Room::factory()->create(['number' => '101', 'category_id' => null]);

        $this->actingAs($this->fo())
            ->get(route('setup.rooms.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('rooms.0.category', null)->etc());

        $this->put(route('setup.rooms.update', $room), [
            'number' => '102',
            'floor_id' => $room->floor_id,
            'category_id' => '',
        ])->assertSessionHasNoErrors();

        $this->assertSame('102', $room->fresh()->number);
        $this->assertNull($room->fresh()->category_id);
    }

    public function test_setup_can_add_a_room_without_a_category(): void
    {
        $floor = Floor::factory()->create();

        $this->actingAs($this->fo())
            ->post(route('setup.rooms.store'), ['number' => '101', 'floor_id' => $floor->id, 'category_id' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull(Room::query()->sole()->category_id);
    }
}
