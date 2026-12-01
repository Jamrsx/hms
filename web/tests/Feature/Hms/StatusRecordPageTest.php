<?php

namespace Tests\Feature\Hms;

use App\Enums\RoomStatus;
use App\Enums\StatusEvent;
use App\Http\Controllers\StatusRecordController;
use App\Models\Room;
use App\Models\StatusRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StatusRecordPageTest extends TestCase
{
    use RefreshDatabase;

    private User $fo;

    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fo = User::factory()->frontOffice()->create(['name' => 'Fiona Front']);
        $this->supervisor = User::factory()->supervisor()->create(['name' => 'Sam Cruz']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function record(array $attributes = [], ?string $at = null): StatusRecord
    {
        $record = StatusRecord::factory()->create(array_merge(['user_id' => $this->fo->id], $attributes));

        if ($at !== null) {
            DB::table('status_records')->where('id', $record->id)->update(['created_at' => $at]);
        }

        return $record;
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function page(array $query = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->fo)->get(route('records.index', $query));
    }

    /**
     * @return list<int>
     */
    private function ids(Assert $page): array
    {
        return collect($page->toArray()['props']['records']['data'])->pluck('id')->all();
    }

    public function test_front_office_and_supervisor_can_open_the_log_and_housekeeper_cannot(): void
    {
        $this->record();

        $this->page()->assertOk()->assertInertia(fn (Assert $page) => $page->component('records/index'));
        $this->page([], $this->supervisor)->assertOk();

        $housekeeper = User::factory()->housekeeper($this->supervisor)->create();
        $this->assertNotSame(200, $this->page([], $housekeeper)->getStatusCode());

        auth()->logout();
        $this->get(route('records.index'))->assertRedirect();
    }

    public function test_rows_show_labels_names_and_on_behalf_of(): void
    {
        $housekeeper = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Hana Cleaner']);
        $room = Room::factory()->create(['number' => '204']);
        $this->record([
            'room_id' => $room->id,
            'user_id' => $this->supervisor->id,
            'on_behalf_of_id' => $housekeeper->id,
            'subject_user_id' => $housekeeper->id,
            'event' => StatusEvent::Finished,
            'from_status' => RoomStatus::Cleaning,
            'to_status' => RoomStatus::Inspection,
            'note' => 'Done early',
        ]);

        $this->page()->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 1)
            ->where('records.data.0.roomNumber', '204')
            ->where('records.data.0.actor', 'Sam Cruz')
            ->where('records.data.0.onBehalfOf', 'Hana Cleaner')
            ->where('records.data.0.subject', 'Hana Cleaner')
            ->where('records.data.0.event', 'Finished')
            ->where('records.data.0.from', 'Cleaning')
            ->where('records.data.0.to', 'Inspection')
            ->where('records.data.0.note', 'Done early')
            ->has('records.data.0.at'));
    }

    public function test_shift_events_have_no_room(): void
    {
        $this->record(['room_id' => null, 'event' => StatusEvent::ShiftIn, 'from_status' => null, 'to_status' => null]);

        $this->page()->assertInertia(fn (Assert $page) => $page
            ->where('records.data.0.roomNumber', null)
            ->where('records.data.0.event', 'Timed in')
            ->where('records.data.0.from', null));
    }

    public function test_filter_by_room_returns_only_that_rooms_rows(): void
    {
        $a = Room::factory()->create(['number' => '101']);
        $b = Room::factory()->create(['number' => '102']);
        $this->record(['room_id' => $a->id]);
        $this->record(['room_id' => $a->id]);
        $this->record(['room_id' => $b->id]);

        $this->page(['room' => $a->id])->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 2)
            ->where('records.data.0.roomNumber', '101')
            ->where('records.data.1.roomNumber', '101'));
    }

    public function test_date_range_is_inclusive_of_both_whole_days(): void
    {
        $this->record([], '2026-03-09 23:59:59');
        $this->record([], '2026-03-10 00:00:00');
        $this->record([], '2026-03-12 23:59:59');
        $this->record([], '2026-03-13 00:00:00');

        $this->page(['from' => '2026-03-10', 'to' => '2026-03-12'])
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 2));
        $this->page(['from' => '2026-03-12', 'to' => '2026-03-12'])
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1));
        $this->page(['from' => '2026-03-13'])
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1));
        $this->page(['to' => '2026-03-09'])
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1));
    }

    public function test_user_filter_matches_actor_subject_and_on_behalf_of(): void
    {
        $person = User::factory()->housekeeper($this->supervisor)->create();
        $other = User::factory()->housekeeper($this->supervisor)->create();
        $room = Room::factory()->create();

        $asActor = $this->record(['room_id' => $room->id, 'user_id' => $person->id]);
        $asSubject = $this->record(['room_id' => $room->id, 'subject_user_id' => $person->id]);
        $asOnBehalf = $this->record(['room_id' => $room->id, 'user_id' => $this->supervisor->id, 'on_behalf_of_id' => $person->id]);
        $this->record(['room_id' => $room->id, 'subject_user_id' => $other->id]);

        $this->page(['user' => $person->id])->assertInertia(function (Assert $page) use ($asActor, $asSubject, $asOnBehalf) {
            $this->assertEqualsCanonicalizing([$asActor->id, $asSubject->id, $asOnBehalf->id], $this->ids($page));
        });
    }

    public function test_user_filter_cannot_bypass_the_other_filters(): void
    {
        $person = User::factory()->housekeeper($this->supervisor)->create();
        $roomA = Room::factory()->create();
        $roomB = Room::factory()->create();

        $match = $this->record(['room_id' => $roomA->id, 'user_id' => $person->id, 'event' => StatusEvent::Started]);
        $this->record(['room_id' => $roomA->id, 'subject_user_id' => $person->id, 'event' => StatusEvent::Assigned]);
        $this->record(['room_id' => $roomB->id, 'user_id' => $person->id, 'event' => StatusEvent::Started]);
        $this->record(['room_id' => $roomA->id, 'event' => StatusEvent::Started]);

        $this->page(['user' => $person->id, 'room' => $roomA->id, 'event' => 'started'])
            ->assertInertia(fn (Assert $page) => $this->assertSame([$match->id], $this->ids($page)));
    }

    public function test_event_filter(): void
    {
        $this->record(['event' => StatusEvent::Approved]);
        $this->record(['event' => StatusEvent::SentBack]);
        $this->record(['event' => StatusEvent::SentBack]);

        $this->page(['event' => 'sent_back'])->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 2)
            ->where('records.data.0.event', 'Sent back'));
    }

    public function test_newest_first_with_id_as_tie_breaker(): void
    {
        $first = $this->record();
        $second = $this->record();
        $third = $this->record();
        DB::table('status_records')->update(['created_at' => '2026-03-10 09:00:00']);
        DB::table('status_records')->where('id', $first->id)->update(['created_at' => '2026-03-11 09:00:00']);

        $this->page()->assertInertia(fn (Assert $page) => $this->assertSame(
            [$first->id, $third->id, $second->id],
            $this->ids($page),
        ));
    }

    public function test_pagination_is_fifty_and_links_keep_filters(): void
    {
        $room = Room::factory()->create();
        StatusRecord::factory()->count(55)->create(['user_id' => $this->fo->id, 'room_id' => $room->id]);
        StatusRecord::factory()->count(3)->create(['user_id' => $this->fo->id]);

        $this->page(['room' => $room->id])->assertInertia(function (Assert $page) use ($room) {
            $page->has('records.data', 50)->where('records.total', 55);
            $next = $page->toArray()['props']['records']['next_page_url'];
            $this->assertStringContainsString('room='.$room->id, $next);
            $this->assertStringContainsString('page=2', $next);
        });

        $this->page(['room' => $room->id, 'page' => 2])
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 5));
    }

    public function test_invalid_filters_render_the_page_with_errors(): void
    {
        $this->record();

        foreach ([
            ['from' => 'nonsense'],
            ['from' => '2026-02-31'],
            ['to' => '10/03/2026'],
            ['from' => '2026-03-12', 'to' => '2026-03-10'],
            ['room' => '9999'],
            ['room' => 'abc'],
            ['user' => '9999'],
            ['event' => 'exploded'],
            ['room' => ['1']],
        ] as $query) {
            $this->page($query)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('records/index')
                ->has('records.data')
                ->where('filterErrors', fn ($errors) => count($errors) > 0));
        }
    }

    public function test_valid_filters_have_no_errors_and_options_include_inactive_staff_and_all_rooms(): void
    {
        User::factory()->housekeeper($this->supervisor)->inactive()->create(['name' => 'Gone Person']);
        Room::factory()->count(3)->create();

        $this->page()->assertInertia(fn (Assert $page) => $page
            ->where('filterErrors', [])
            ->has('options.rooms', 3)
            ->where('options.users', fn ($users) => collect($users)->contains(
                fn ($user) => $user['name'] === 'Gone Person' && $user['active'] === false,
            ))
            ->has('options.events', count(StatusEvent::cases())));
    }

    public function test_listing_does_not_query_per_row(): void
    {
        $housekeeper = User::factory()->housekeeper($this->supervisor)->create();
        foreach (range(1, 12) as $ignored) {
            $this->record([
                'room_id' => Room::factory()->create()->id,
                'on_behalf_of_id' => $housekeeper->id,
                'subject_user_id' => $housekeeper->id,
            ]);
        }

        $this->actingAs($this->fo);
        DB::enableQueryLog();
        $this->get(route('records.index'))->assertOk();

        $this->assertLessThan(20, count(DB::getQueryLog()));
    }

    public function test_status_records_are_read_only_over_http(): void
    {
        $this->assertTrue(Route::has('records.index'));

        $writes = collect(Route::getRoutes()->getRoutes())->filter(function ($route) {
            $touches = str_starts_with($route->uri(), 'records')
                || str_contains($route->uri(), 'status-record')
                || str_starts_with((string) $route->getName(), 'records.')
                || $route->getControllerClass() === StatusRecordController::class;

            return $touches && array_diff($route->methods(), ['GET', 'HEAD']) !== [];
        });

        $this->assertCount(0, $writes);
    }
}
