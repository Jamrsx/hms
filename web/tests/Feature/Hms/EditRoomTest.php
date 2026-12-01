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
 * Editing a room's details from its panel on the rooms board.
 */
class EditRoomTest extends TestCase
{
    use RefreshDatabase;

    private function fo(): User
    {
        return User::factory()->frontOffice()->create();
    }

    public function test_front_office_edits_details_and_new_floor_and_category_are_created(): void
    {
        $room = Room::factory()->create(['number' => '2', 'category_id' => null, 'status' => RoomStatus::Dirty]);

        $this->actingAs($this->fo())
            ->from(route('rooms.index', ['room' => $room->id]))
            ->put(route('rooms.update', $room), [
                'number' => '202',
                'floor' => '2nd floor',
                'category' => 'Deluxe',
                'notes' => 'Corner room',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('rooms.index', ['room' => $room->id]));

        $room->refresh();
        $this->assertSame('202', $room->number);
        $this->assertSame('2nd floor', $room->floor->name);
        $this->assertSame('Deluxe', $room->category?->name);
        $this->assertSame('Corner room', $room->notes);
        $this->assertSame(RoomStatus::Dirty, $room->status);
    }

    public function test_existing_category_is_reused_whatever_the_letter_case(): void
    {
        $category = Category::factory()->create(['name' => 'Premium']);
        $room = Room::factory()->create(['category_id' => null]);

        $this->actingAs($this->fo())
            ->put(route('rooms.update', $room), [
                'number' => $room->number,
                'floor' => $room->floor->name,
                'category' => ' premium ',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame($category->id, $room->fresh()->category_id);
        $this->assertDatabaseCount('categories', 1);
    }

    public function test_unchanged_names_keep_the_rooms_own_floor_and_category_among_namesakes(): void
    {
        Floor::factory()->create(['name' => 'Annex']);
        Category::factory()->create(['name' => 'Suite']);
        $floor = Floor::factory()->create(['name' => 'Annex']);
        $category = Category::factory()->create(['name' => 'Suite']);
        $room = Room::factory()->for($floor)->for($category)->create();

        $this->actingAs($this->fo())
            ->put(route('rooms.update', $room), ['number' => '900', 'floor' => 'Annex', 'category' => 'Suite'])
            ->assertSessionHasNoErrors();

        $room->refresh();
        $this->assertSame($floor->id, $room->floor_id);
        $this->assertSame($category->id, $room->category_id);
    }

    public function test_blank_category_and_notes_clear_them(): void
    {
        $room = Room::factory()->create(['notes' => 'Old note']);

        $this->actingAs($this->fo())
            ->put(route('rooms.update', $room), [
                'number' => $room->number,
                'floor' => $room->floor->name,
                'category' => '',
                'notes' => '',
            ])
            ->assertSessionHasNoErrors();

        $this->assertNull($room->fresh()->category_id);
        $this->assertNull($room->fresh()->notes);
    }

    /**
     * @param  array<string, string>  $change
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_changes_nothing(array $change, string $field): void
    {
        Room::factory()->create(['number' => '101']);
        $room = Room::factory()->create(['number' => '102']);

        $this->actingAs($this->fo())
            ->put(route('rooms.update', $room), $change + [
                'number' => '103',
                'floor' => 'Brand new floor',
                'category' => 'Brand new category',
            ])
            ->assertSessionHasErrors($field)
            ->assertInertiaFlashMissing('toast');

        $this->assertSame('102', $room->fresh()->number);
        $this->assertDatabaseMissing('floors', ['name' => 'Brand new floor']);
        $this->assertDatabaseMissing('categories', ['name' => 'Brand new category']);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'number of another room' => [['number' => '101'], 'number'],
            'blank floor' => [['floor' => ' '], 'floor'],
            'long category' => [['category' => str_repeat('a', 101)], 'category'],
            'long notes' => [['notes' => str_repeat('a', 1001)], 'notes'],
        ];
    }

    public function test_supervisor_cannot_edit_details_or_see_the_notes(): void
    {
        $room = Room::factory()->create(['number' => '102', 'notes' => 'Front Office only']);
        $supervisor = User::factory()->supervisor()->create();

        $this->actingAs($supervisor)
            ->put(route('rooms.update', $room), ['number' => '103', 'floor' => '1'])
            ->assertForbidden();

        $this->assertSame('102', $room->fresh()->number);

        $this->get(route('rooms.index', ['room' => $room->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->reloadOnly('selectedRoom', fn (Assert $reload) => $reload
                    ->where('selectedRoom.can.edit', false)
                    ->where('selectedRoom.notes', null)
                    ->etc())
                ->etc());
    }

    public function test_front_office_panel_offers_editing_with_the_notes(): void
    {
        $room = Room::factory()->create(['notes' => 'Corner room']);

        $this->actingAs($this->fo())
            ->get(route('rooms.index', ['room' => $room->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->reloadOnly('selectedRoom', fn (Assert $reload) => $reload
                    ->where('selectedRoom.can.edit', true)
                    ->where('selectedRoom.notes', 'Corner room')
                    ->etc())
                ->etc());
    }
}
