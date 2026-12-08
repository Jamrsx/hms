<?php

namespace Tests\Feature\Hms;

use App\Enums\CleaningTaskStatus;
use App\Enums\CleaningTaskType;
use App\Enums\RoomStatus;
use App\Models\Category;
use App\Models\CleaningTask;
use App\Models\Device;
use App\Models\Floor;
use App\Models\ProblemReport;
use App\Models\Room;
use App\Models\Shift;
use App\Models\StaffRequest;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every action tells the user it worked. Failures are shown by the client from the errors and HTTP status.
 */
class ActionFeedbackTest extends TestCase
{
    use RefreshDatabase;

    /** Opening a notification takes the user to its page, which is its feedback. */
    private const WITHOUT_MESSAGE = ['notifications.read'];

    private User $fo;

    private User $supervisor;

    private User $housekeeper;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('public');

        $this->fo = User::factory()->frontOffice()->create();
        $this->supervisor = User::factory()->supervisor()->create(['name' => 'Ben Cruz']);
        $this->housekeeper = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Ana Reyes']);
    }

    private function room(RoomStatus $status = RoomStatus::Ready, string $number = '101'): Room
    {
        return Room::factory()->create(['number' => $number, 'status' => $status]);
    }

    private function cleaningTask(
        RoomStatus $roomStatus,
        CleaningTaskStatus $status,
        CleaningTaskType $type = CleaningTaskType::Checkout,
    ): CleaningTask {
        $room = $this->room($roomStatus);
        $room->forceFill(['current_housekeeper_id' => $this->housekeeper->id])->save();

        return CleaningTask::factory()->for($room)->create([
            'type' => $type,
            'status' => $status,
            'housekeeper_id' => $this->housekeeper->id,
            'started_at' => $status === CleaningTaskStatus::Assigned ? null : now()->subMinutes(20),
        ]);
    }

    /**
     * @param  Closure(self): TestResponse  $action
     */
    #[DataProvider('actions')]
    public function test_action_confirms_success(Closure $action, string $message): void
    {
        $action($this)
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => $message]);
    }

    /**
     * Keyed by route name, with " (case)" after it when a route has more than one message.
     *
     * @return array<string, array{Closure(self): TestResponse, string}>
     */
    public static function actions(): array
    {
        $password = 'N3w-Secure-Passw0rd!';

        return [
            'rooms.store' => [fn (self $t) => $t->actingAs($t->fo)->post(route('rooms.store'), ['floor' => '1', 'number' => '101']), 'Room 101 added.'],
            'rooms.update' => [fn (self $t) => $t->actingAs($t->fo)->put(route('rooms.update', $t->room()), ['floor' => '1', 'number' => '102']), 'Room 102 updated.'],
            'rooms.occupied' => [fn (self $t) => $t->actingAs($t->fo)->post(route('rooms.occupied', $t->room()), ['expected_status' => 'ready']), 'Room 101 is now Occupied.'],
            'rooms.checked-out' => [fn (self $t) => $t->actingAs($t->fo)->post(route('rooms.checked-out', $t->room(RoomStatus::Occupied)), ['expected_status' => 'occupied']), 'Room 101 checked out. It is now Dirty.'],
            'rooms.urgent' => [fn (self $t) => $t->actingAs($t->fo)->post(route('rooms.urgent', $t->room(RoomStatus::Dirty)), ['expected_status' => 'dirty', 'urgent' => true]), 'Room 101 marked urgent.'],
            'rooms.urgent (cleared)' => [function (self $t) {
                $room = $t->room(RoomStatus::Dirty);
                $room->forceFill(['is_urgent' => true])->save();

                return $t->actingAs($t->fo)->post(route('rooms.urgent', $room), ['expected_status' => 'dirty', 'urgent' => false]);
            }, 'Room 101 is no longer urgent.'],
            'rooms.out-of-order.set' => [fn (self $t) => $t->actingAs($t->fo)->post(route('rooms.out-of-order.set', $t->room()), ['expected_status' => 'ready']), 'Room 101 is now Out of order.'],
            'rooms.out-of-order.clear' => [fn (self $t) => $t->actingAs($t->fo)->post(route('rooms.out-of-order.clear', $t->room(RoomStatus::OutOfOrder)), ['expected_status' => 'out_of_order', 'to' => 'dirty']), 'Room 101 is back in service as Dirty.'],
            'rooms.assign' => [fn (self $t) => $t->assignRooms([$t->room(RoomStatus::Dirty)]), 'Room 101 assigned to Ana Reyes.'],
            'rooms.assign (several)' => [fn (self $t) => $t->assignRooms([$t->room(RoomStatus::Dirty), $t->room(RoomStatus::Dirty, '102')]), '2 rooms assigned to Ana Reyes.'],
            'rooms.unassign' => [fn (self $t) => $t->actingAs($t->fo)->post(route('rooms.unassign', $t->cleaningTask(RoomStatus::Assigned, CleaningTaskStatus::Assigned)->room), ['expected_status' => 'assigned']), 'Room 101 unassigned.'],

            'tasks.start' => [fn (self $t) => $t->onTask('start', RoomStatus::Assigned, CleaningTaskStatus::Assigned, ['eta' => now()->addMinutes(30)->toIso8601String()]), 'Cleaning started in room 101 for Ana Reyes.'],
            'tasks.eta' => [fn (self $t) => $t->onTask('eta', RoomStatus::Cleaning, CleaningTaskStatus::Cleaning, ['eta' => now()->addMinutes(30)->toIso8601String()]), 'ETA updated for room 101.'],
            'tasks.finish' => [fn (self $t) => $t->onTask('finish', RoomStatus::Cleaning, CleaningTaskStatus::Cleaning), 'Cleaning finished in room 101. It is waiting for inspection.'],
            'tasks.refuse' => [fn (self $t) => $t->onTask('refuse', RoomStatus::Occupied, CleaningTaskStatus::Assigned, [], CleaningTaskType::StayOver), 'Refused / DND recorded for room 101.'],
            'tasks.approve' => [fn (self $t) => $t->onTask('approve', RoomStatus::Inspection, CleaningTaskStatus::Inspection), 'Room 101 approved. It is now Ready.'],
            'tasks.approve (stay-over)' => [fn (self $t) => $t->onTask('approve', RoomStatus::Occupied, CleaningTaskStatus::Inspection, [], CleaningTaskType::StayOver), 'Make-up approved for room 101.'],
            'tasks.send-back' => [fn (self $t) => $t->onTask('send-back', RoomStatus::Inspection, CleaningTaskStatus::Inspection, ['note' => 'Redo the bathroom']), 'Room 101 sent back to Ana Reyes.'],

            'problems.store' => [fn (self $t) => $t->actingAs($t->fo)->post(route('problems.store'), [
                'room_id' => $t->room()->id,
                'description' => 'Leaking tap',
                'photos' => [UploadedFile::fake()->image('a.jpg')],
            ]), 'Problem reported for room 101.'],
            'problems.resolve' => [fn (self $t) => $t->actingAs($t->fo)->post(route('problems.resolve', ProblemReport::factory()->for($t->room())->create())), 'Problem in room 101 resolved.'],
            'problems.out-of-order' => [fn (self $t) => $t->actingAs($t->fo)->post(route('problems.out-of-order', ProblemReport::factory()->for($t->room())->create()), ['expected_status' => 'ready']), 'Room 101 is now Out of order.'],

            'requests.store' => [fn (self $t) => $t->actingAs($t->fo)->post(route('requests.store'), ['to_side' => 'housekeeping', 'message' => 'Towels please']), 'Request sent to Housekeeping.'],
            'requests.confirm' => [fn (self $t) => $t->actingAs($t->supervisor)->post(route('requests.confirm', StaffRequest::factory()->create())), 'Request confirmed.'],
            'requests.decline' => [fn (self $t) => $t->actingAs($t->supervisor)->post(route('requests.decline', StaffRequest::factory()->create()), ['reply' => 'None left']), 'Request declined.'],
            'requests.complete' => [fn (self $t) => $t->actingAs($t->supervisor)->post(route('requests.complete', StaffRequest::factory()->confirmed($t->supervisor)->create())), 'Request completed.'],

            'shifts.time-in' => [fn (self $t) => $t->actingAs($t->supervisor)->post(route('shifts.time-in'), ['user_id' => $t->housekeeper->id]), 'Ana Reyes timed in.'],
            'shifts.time-out' => [function (self $t) {
                Shift::factory()->create(['user_id' => $t->housekeeper->id]);

                return $t->actingAs($t->supervisor)->post(route('shifts.time-out'), ['user_id' => $t->housekeeper->id]);
            }, 'Ana Reyes timed out.'],

            'staff.store' => [fn (self $t) => $t->actingAs($t->supervisor)->post(route('staff.store'), ['name' => 'Hana Lim', 'email' => 'hana@example.com', 'password' => 'temporary-pass-123']), 'Account created for Hana Lim.'],
            'staff.update' => [fn (self $t) => $t->actingAs($t->supervisor)->put(route('staff.update', $t->housekeeper), ['name' => 'Ana Cruz', 'email' => 'ana@example.com']), 'Account updated for Ana Cruz.'],
            'staff.deactivate' => [fn (self $t) => $t->actingAs($t->supervisor)->post(route('staff.deactivate', $t->housekeeper)), 'Account deactivated for Ana Reyes.'],
            'staff.reactivate' => [function (self $t) {
                $t->housekeeper->forceFill(['is_active' => false, 'deactivated_at' => now()])->save();

                return $t->actingAs($t->supervisor)->post(route('staff.reactivate', $t->housekeeper));
            }, 'Account reactivated for Ana Reyes.'],
            'staff.reset-password' => [fn (self $t) => $t->actingAs($t->supervisor)->post(route('staff.reset-password', $t->housekeeper), ['password' => 'temporary-pass-123']), 'Password reset for Ana Reyes.'],
            'staff.move' => [fn (self $t) => $t->actingAs($t->fo)->post(route('staff.move'), ['housekeeper_ids' => [$t->housekeeper->id], 'supervisor_id' => $t->supervisor->id]), '1 housekeeper moved to Ben Cruz.'],

            'setup.floors.store' => [fn (self $t) => $t->actingAs($t->fo)->post(route('setup.floors.store'), ['name' => 'Annex', 'sort_order' => 1]), 'Floor Annex added.'],
            'setup.devices.store' => [fn (self $t) => $t->actingAs($t->fo)->post(route('setup.devices.store'), ['name' => 'Tablet 1']), 'Tablet 1 added.'],
            'setup.devices.code' => [fn (self $t) => $t->actingAs($t->fo)->post(route('setup.devices.code', $t->device())), 'New setup code made for Tablet 1.'],
            'setup.devices.block' => [fn (self $t) => $t->actingAs($t->fo)->post(route('setup.devices.block', $t->device())), 'Tablet 1 blocked.'],
            'setup.floors.update' => [fn (self $t) => $t->actingAs($t->fo)->put(route('setup.floors.update', Floor::factory()->create()), ['name' => 'Annex', 'sort_order' => 1]), 'Floor Annex updated.'],
            'setup.floors.destroy' => [fn (self $t) => $t->actingAs($t->fo)->delete(route('setup.floors.destroy', Floor::factory()->create(['name' => 'Annex']))), 'Floor Annex deleted.'],
            'setup.categories.store' => [fn (self $t) => $t->actingAs($t->fo)->post(route('setup.categories.store'), ['name' => 'Deluxe']), 'Category Deluxe added.'],
            'setup.categories.update' => [fn (self $t) => $t->actingAs($t->fo)->put(route('setup.categories.update', Category::factory()->create()), ['name' => 'Deluxe']), 'Category Deluxe updated.'],
            'setup.categories.destroy' => [fn (self $t) => $t->actingAs($t->fo)->delete(route('setup.categories.destroy', Category::factory()->create(['name' => 'Deluxe']))), 'Category Deluxe deleted.'],
            'setup.rooms.store' => [fn (self $t) => $t->actingAs($t->fo)->post(route('setup.rooms.store'), ['number' => '101', 'floor_id' => Floor::factory()->create()->id]), 'Room 101 added.'],
            'setup.rooms.update' => [function (self $t) {
                $room = $t->room();

                return $t->actingAs($t->fo)->put(route('setup.rooms.update', $room), ['number' => '102', 'floor_id' => $room->floor_id]);
            }, 'Room 102 updated.'],
            'setup.rooms.destroy' => [fn (self $t) => $t->actingAs($t->fo)->delete(route('setup.rooms.destroy', $t->room())), 'Room 101 deleted.'],
            'setup.hotel.update' => [fn (self $t) => $t->actingAs($t->fo)->put(route('setup.hotel.update'), ['name' => 'Seaview', 'address' => '1 Beach Rd']), 'Hotel details updated.'],

            'notifications.read-all' => [fn (self $t) => $t->actingAs($t->fo)->post(route('notifications.read-all')), 'All notifications marked as read.'],
            'profile.update' => [fn (self $t) => $t->actingAs($t->fo)->patch(route('profile.update'), ['name' => 'Maria', 'email' => 'maria@example.com']), 'Profile updated.'],
            'user-password.update' => [fn (self $t) => $t->actingAs($t->fo)->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => $password,
                'password_confirmation' => $password,
            ]), 'Password updated.'],
            'password.change.update' => [function (self $t) use ($password) {
                $t->fo->forceFill(['must_change_password' => true])->save();

                return $t->actingAs($t->fo)->put(route('password.change.update'), ['password' => $password, 'password_confirmation' => $password]);
            }, 'Password changed.'],
        ];
    }

    private function device(): Device
    {
        $device = (new Device)->forceFill(['name' => 'Tablet 1', 'created_by' => $this->fo->id]);
        $device->save();

        return $device;
    }

    /**
     * Add a new action to actions() along with its message.
     */
    public function test_every_action_route_has_a_success_message(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => str_starts_with($route->getActionName(), 'App\\Http\\Controllers\\')
                && ! str_starts_with($route->getName() ?? '', 'api.')
                && array_diff($route->methods(), ['GET', 'HEAD']) !== [])
            ->map(fn (RoutingRoute $route) => $route->getName() ?? $route->uri())
            ->all();

        $covered = array_map(fn (string $key) => explode(' (', $key)[0], array_keys(self::actions()));

        $this->assertEqualsCanonicalizing(
            array_values(array_unique($routes)),
            array_values(array_unique([...$covered, ...self::WITHOUT_MESSAGE])),
        );
    }

    public function test_refused_action_returns_the_reason_and_no_success_message(): void
    {
        $this->actingAs($this->fo)
            ->post(route('rooms.occupied', $this->room(RoomStatus::Dirty)), ['expected_status' => 'ready'])
            ->assertSessionHasErrors('room')
            ->assertInertiaFlashMissing('toast');
    }

    /**
     * @param  list<Room>  $rooms
     */
    private function assignRooms(array $rooms): TestResponse
    {
        Shift::factory()->create(['user_id' => $this->housekeeper->id]);

        return $this->actingAs($this->fo)->post(route('rooms.assign'), [
            'room_ids' => array_map(fn (Room $room) => $room->id, $rooms),
            'housekeeper_id' => $this->housekeeper->id,
            'type' => 'checkout',
            'expected_status' => collect($rooms)->mapWithKeys(fn (Room $room) => [$room->id => 'dirty'])->all(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function onTask(
        string $step,
        RoomStatus $roomStatus,
        CleaningTaskStatus $status,
        array $data = [],
        CleaningTaskType $type = CleaningTaskType::Checkout,
    ): TestResponse {
        Shift::factory()->create(['user_id' => $this->housekeeper->id]);

        return $this->actingAs($this->supervisor)->post(
            route("tasks.{$step}", $this->cleaningTask($roomStatus, $status, $type)),
            ['expected_status' => $roomStatus->value, ...$data],
        );
    }
}
