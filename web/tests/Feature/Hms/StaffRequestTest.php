<?php

namespace Tests\Feature\Hms;

use App\Actions\Requests\CompleteStaffRequest;
use App\Enums\RequestSide;
use App\Enums\StaffRequestStatus;
use App\Models\Room;
use App\Models\Shift;
use App\Models\StaffRequest;
use App\Models\User;
use App\Notifications\StaffRequestConfirmed;
use App\Notifications\StaffRequestReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StaffRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $fo;

    private User $supervisor;

    private User $housekeeper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fo = User::factory()->frontOffice()->create();
        $this->supervisor = User::factory()->supervisor()->create();
        $this->housekeeper = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Ana Reyes']);
    }

    private function timeIn(User $worker): void
    {
        Shift::factory()->create(['user_id' => $worker->id]);
    }

    public function test_front_office_request_to_housekeeping_notifies_on_shift_supervisors(): void
    {
        Notification::fake();
        $second = User::factory()->supervisor()->create();
        $offShift = User::factory()->supervisor()->create();
        $this->timeIn($this->supervisor);
        $this->timeIn($second);
        $room = Room::factory()->create(['number' => '305']);

        $this->actingAs($this->fo)->post(route('requests.store'), [
            'to_side' => 'housekeeping',
            'room_id' => $room->id,
            'message' => 'Extra towels for 305',
        ])->assertSessionHasNoErrors();

        $request = StaffRequest::query()->sole();
        $this->assertSame($this->fo->id, $request->from_user_id);
        $this->assertSame(RequestSide::Housekeeping, $request->to_side);
        $this->assertSame(StaffRequestStatus::Open, $request->status);
        Notification::assertSentTo([$this->supervisor, $second], StaffRequestReceived::class, function ($notification) {
            $data = $notification->toArray($this->supervisor);

            return $data['kind'] === 'staff_request_received'
                && $data['room_number'] === '305'
                && $data['url'] === '/requests';
        });
        Notification::assertNotSentTo($offShift, StaffRequestReceived::class);
        Notification::assertNotSentTo($this->fo, StaffRequestReceived::class);
    }

    public function test_housekeeping_request_with_nobody_on_shift_goes_to_other_front_office_not_the_sender(): void
    {
        Notification::fake();
        $otherFo = User::factory()->frontOffice()->create();

        $this->actingAs($this->fo)->post(route('requests.store'), [
            'to_side' => 'housekeeping',
            'message' => 'Anyone free?',
        ])->assertSessionHasNoErrors();

        Notification::assertSentTo($otherFo, StaffRequestReceived::class);
        Notification::assertNotSentTo($this->fo, StaffRequestReceived::class);
    }

    public function test_supervisor_on_behalf_of_a_housekeeper_notifies_all_front_office(): void
    {
        Notification::fake();
        $otherFo = User::factory()->frontOffice()->create();
        $inactiveFo = User::factory()->frontOffice()->inactive()->create();

        $this->actingAs($this->supervisor)->post(route('requests.store'), [
            'to_side' => 'front_office',
            'message' => 'Out of cleaning supplies',
            'on_behalf_of_id' => $this->housekeeper->id,
        ])->assertSessionHasNoErrors();

        $request = StaffRequest::query()->sole();
        $this->assertSame($this->supervisor->id, $request->from_user_id);
        $this->assertSame($this->housekeeper->id, $request->on_behalf_of_id);
        Notification::assertSentTo([$this->fo, $otherFo], StaffRequestReceived::class, function ($notification) {
            return str_contains($notification->toArray($this->fo)['title'], 'Ana Reyes');
        });
        Notification::assertNotSentTo($inactiveFo, StaffRequestReceived::class);
    }

    public function test_named_person_is_the_only_one_notified(): void
    {
        Notification::fake();
        $otherFo = User::factory()->frontOffice()->create();

        $this->actingAs($this->supervisor)->post(route('requests.store'), [
            'to_side' => 'front_office',
            'to_user_id' => $otherFo->id,
            'message' => 'Please call me',
        ])->assertSessionHasNoErrors();

        Notification::assertSentTo($otherFo, StaffRequestReceived::class);
        Notification::assertNotSentTo($this->fo, StaffRequestReceived::class);
        $this->assertSame($otherFo->id, StaffRequest::query()->sole()->to_user_id);
    }

    public function test_send_validation(): void
    {
        $uncovered = User::factory()->housekeeper(User::factory()->supervisor()->create())->create();
        $this->timeIn($uncovered->supervisor);
        $this->actingAs($this->supervisor);

        $this->post(route('requests.store'), ['to_side' => 'front_office', 'message' => ''])->assertSessionHasErrors('message');
        $this->post(route('requests.store'), ['to_side' => 'front_office', 'message' => str_repeat('x', 501)])->assertSessionHasErrors('message');
        $this->post(route('requests.store'), ['to_side' => 'lobby', 'message' => 'Hi'])->assertSessionHasErrors('to_side');
        $this->post(route('requests.store'), ['to_side' => 'front_office', 'message' => 'Hi', 'to_user_id' => $this->supervisor->id])
            ->assertSessionHasErrors('to_user_id');
        $this->post(route('requests.store'), ['to_side' => 'front_office', 'message' => 'Hi', 'on_behalf_of_id' => $uncovered->id])
            ->assertSessionHasErrors('on_behalf_of_id');

        $this->assertSame(0, StaffRequest::query()->count());
    }

    public function test_front_office_cannot_send_on_behalf_and_housekeepers_have_no_access(): void
    {
        $this->actingAs($this->fo)->post(route('requests.store'), [
            'to_side' => 'housekeeping',
            'message' => 'Hi',
            'on_behalf_of_id' => $this->housekeeper->id,
        ])->assertSessionHasErrors('on_behalf_of_id');

        $this->assertFalse($this->housekeeper->can('create', StaffRequest::class));
        $this->assertFalse($this->housekeeper->can('viewAny', StaffRequest::class));
    }

    public function test_sender_cannot_confirm_their_own_request(): void
    {
        $request = StaffRequest::factory()->create(['from_user_id' => $this->supervisor->id, 'to_side' => RequestSide::Housekeeping]);

        $this->actingAs($this->supervisor)->post(route('requests.confirm', $request))->assertForbidden();

        $this->assertSame(StaffRequestStatus::Open, $request->fresh()->status);
    }

    public function test_front_office_is_a_fallback_receiver_of_housekeeping_requests(): void
    {
        Notification::fake();
        $sender = User::factory()->frontOffice()->create();

        $this->actingAs($sender)->post(route('requests.store'), ['to_side' => 'housekeeping', 'message' => 'Towels please'])
            ->assertSessionHasNoErrors();

        $request = StaffRequest::query()->sole();
        Notification::assertSentTo($this->fo, StaffRequestReceived::class);
        Notification::assertNotSentTo($sender, StaffRequestReceived::class);

        $this->actingAs($this->fo)->get(route('requests.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('requests.data', 1)
                ->where('requests.data.0.id', $request->id)
                ->where('requests.data.0.can_confirm', true));

        $this->actingAs($sender)->post(route('requests.confirm', $request))->assertForbidden();
        $this->actingAs($this->fo)->post(route('requests.confirm', $request))->assertSessionHasNoErrors();
        $this->actingAs($this->fo)->post(route('requests.complete', $request))->assertSessionHasNoErrors();

        $this->assertSame(StaffRequestStatus::Done, $request->fresh()->status);
    }

    public function test_receiver_confirms_then_either_side_completes(): void
    {
        Notification::fake();
        $request = StaffRequest::factory()->create(['from_user_id' => $this->fo->id, 'to_side' => RequestSide::Housekeeping]);

        $this->actingAs($this->supervisor)->post(route('requests.confirm', $request))->assertSessionHasNoErrors();

        $request->refresh();
        $this->assertSame(StaffRequestStatus::Confirmed, $request->status);
        $this->assertSame($this->supervisor->id, $request->confirmed_by);
        $this->assertNotNull($request->confirmed_at);
        Notification::assertSentTo($this->fo, StaffRequestConfirmed::class, function ($notification) {
            $data = $notification->toArray($this->fo);

            return $data['kind'] === 'staff_request_confirmed' && $data['url'] === '/requests?tab=sent';
        });

        $this->actingAs($this->fo)->post(route('requests.complete', $request))->assertSessionHasNoErrors();

        $request->refresh();
        $this->assertSame(StaffRequestStatus::Done, $request->status);
        $this->assertSame($this->fo->id, $request->done_by);
        $this->assertNotNull($request->done_at);
    }

    public function test_receiver_side_can_complete_and_a_bystander_cannot(): void
    {
        $request = StaffRequest::factory()->confirmed($this->fo)->create([
            'from_user_id' => $this->supervisor->id,
            'to_side' => RequestSide::FrontOffice,
        ]);
        $bystander = User::factory()->supervisor()->create();

        $this->actingAs($bystander)->post(route('requests.complete', $request))->assertForbidden();
        $this->actingAs($this->fo)->post(route('requests.complete', $request))->assertSessionHasNoErrors();

        $this->assertSame(StaffRequestStatus::Done, $request->fresh()->status);
    }

    public function test_completing_an_open_request_fails(): void
    {
        $request = StaffRequest::factory()->create(['from_user_id' => $this->fo->id]);

        $this->actingAs($this->fo)->post(route('requests.complete', $request))->assertForbidden();
        $this->actingAs($this->supervisor)->post(route('requests.complete', $request))->assertForbidden();

        $this->assertSame(StaffRequestStatus::Open, $request->fresh()->status);

        $this->expectException(ValidationException::class);
        app(CompleteStaffRequest::class)->handle($request, $this->fo);
    }

    public function test_a_request_cannot_be_confirmed_twice(): void
    {
        Notification::fake();
        $request = StaffRequest::factory()->confirmed($this->supervisor)->create(['from_user_id' => $this->fo->id]);

        $this->actingAs($this->supervisor)->post(route('requests.confirm', $request))->assertForbidden();

        Notification::assertNothingSent();
    }

    public function test_named_recipient_confirms_even_from_the_other_role(): void
    {
        $request = StaffRequest::factory()->create([
            'from_user_id' => $this->fo->id,
            'to_side' => RequestSide::Housekeeping,
            'to_user_id' => $this->supervisor->id,
        ]);

        $this->actingAs($this->supervisor)->post(route('requests.confirm', $request))->assertSessionHasNoErrors();

        $this->assertSame(StaffRequestStatus::Confirmed, $request->fresh()->status);
    }

    public function test_index_lists_received_and_sent_with_status_filter(): void
    {
        $received = StaffRequest::factory()->create(['from_user_id' => $this->fo->id, 'to_side' => RequestSide::Housekeeping, 'message' => 'Towels']);
        StaffRequest::factory()->confirmed($this->supervisor)->create(['from_user_id' => $this->fo->id, 'to_side' => RequestSide::Housekeeping, 'message' => 'Linen']);
        StaffRequest::factory()->create(['from_user_id' => $this->supervisor->id, 'to_side' => RequestSide::FrontOffice, 'message' => 'Keys']);

        $this->actingAs($this->supervisor)->get(route('requests.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('requests/index')
                ->where('filters.tab', 'received')
                ->has('requests.data', 2)
                ->where('requests.data.0.can_confirm', fn ($value) => $value === false || $value === true));

        $this->actingAs($this->supervisor)->get(route('requests.index', ['status' => 'open']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('requests.data', 1)
                ->where('requests.data.0.id', $received->id)
                ->where('requests.data.0.can_confirm', true));

        $this->actingAs($this->supervisor)->get(route('requests.index', ['tab' => 'sent']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('requests.data', 1)
                ->where('requests.data.0.message', 'Keys'));

        $this->actingAs($this->fo)->get(route('requests.index', ['tab' => 'sent']))
            ->assertInertia(fn (Assert $page) => $page->has('requests.data', 2));
    }

    public function test_received_leaves_out_my_own_requests_and_sent_keeps_them(): void
    {
        $colleague = User::factory()->frontOffice()->create();
        // Front Office is also a receiver of housekeeping requests, so both of these reach that side.
        $own = StaffRequest::factory()->create(['from_user_id' => $this->fo->id, 'to_side' => RequestSide::Housekeeping]);
        $received = StaffRequest::factory()->create(['from_user_id' => $colleague->id, 'to_side' => RequestSide::Housekeeping]);

        $this->actingAs($this->fo)->get(route('requests.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('requests.data', 1)
                ->where('requests.data.0.id', $received->id));

        $this->actingAs($this->fo)->get(route('requests.index', ['tab' => 'sent']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('requests.data', 1)
                ->where('requests.data.0.id', $own->id));
    }
}
