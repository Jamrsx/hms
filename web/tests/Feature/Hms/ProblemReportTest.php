<?php

namespace Tests\Feature\Hms;

use App\Enums\ProblemReportStatus;
use App\Enums\RoomStatus;
use App\Models\ProblemReport;
use App\Models\ProblemReportPhoto;
use App\Models\Room;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\ProblemReported;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProblemReportTest extends TestCase
{
    use RefreshDatabase;

    private User $fo;

    private User $supervisor;

    private User $housekeeper;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->fo = User::factory()->frontOffice()->create();
        $this->supervisor = User::factory()->supervisor()->create();
        $this->housekeeper = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Ana Reyes']);
        $this->room = Room::factory()->create(['number' => '204', 'status' => RoomStatus::Dirty]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'room_id' => $this->room->id,
            'description' => 'Leak under the bathroom sink.',
            'photos' => [
                UploadedFile::fake()->image('a.jpg'),
                UploadedFile::fake()->image('b.png'),
            ],
            ...$overrides,
        ];
    }

    public function test_report_with_two_photos_stores_files_and_rows(): void
    {
        Notification::fake();

        $this->actingAs($this->supervisor)->post(route('problems.store'), $this->payload())
            ->assertRedirect();

        $report = ProblemReport::query()->with('photos')->sole();
        $this->assertSame($this->supervisor->id, $report->reported_by);
        $this->assertNull($report->on_behalf_of_id);
        $this->assertSame(ProblemReportStatus::Open, $report->status);
        $this->assertCount(2, $report->photos);

        foreach ($report->photos as $photo) {
            $this->assertStringStartsWith("problem-reports/{$report->id}/", $photo->path);
            Storage::disk('public')->assertExists($photo->path);
        }
        $this->assertEqualsCanonicalizing(['a.jpg', 'b.png'], $report->photos->pluck('original_name')->all());
    }

    public function test_front_office_can_report_for_themselves(): void
    {
        Notification::fake();

        $this->actingAs($this->fo)->post(route('problems.store'), $this->payload())->assertRedirect();

        $this->assertSame($this->fo->id, ProblemReport::query()->sole()->reported_by);
    }

    public function test_housekeeper_cannot_report_through_the_web_app(): void
    {
        $this->actingAs($this->housekeeper)->post(route('problems.store'), $this->payload())->assertRedirect(route('login'));

        $this->assertSame(0, ProblemReport::query()->count());
    }

    public function test_pdf_is_rejected(): void
    {
        $this->actingAs($this->supervisor)->post(route('problems.store'), $this->payload([
            'photos' => [UploadedFile::fake()->create('a.pdf', 100, 'application/pdf')],
        ]))->assertSessionHasErrors('photos.0');

        $this->assertSame(0, ProblemReport::query()->count());
    }

    public function test_nine_megabyte_image_is_rejected(): void
    {
        $this->actingAs($this->supervisor)->post(route('problems.store'), $this->payload([
            'photos' => [UploadedFile::fake()->image('big.jpg')->size(9000)],
        ]))->assertSessionHasErrors('photos.0');

        $this->assertSame(0, ProblemReport::query()->count());
    }

    public function test_six_photos_are_rejected(): void
    {
        $photos = array_map(fn (int $n) => UploadedFile::fake()->image("p{$n}.jpg"), range(1, 6));

        $this->actingAs($this->supervisor)->post(route('problems.store'), $this->payload(['photos' => $photos]))
            ->assertSessionHasErrors('photos');

        $this->assertSame(0, ProblemReport::query()->count());
    }

    public function test_zero_photos_are_rejected(): void
    {
        $this->actingAs($this->supervisor)->post(route('problems.store'), $this->payload(['photos' => []]))
            ->assertSessionHasErrors('photos');

        $this->actingAs($this->supervisor)->post(route('problems.store'), $this->payload(['photos' => null]))
            ->assertSessionHasErrors('photos');

        $this->assertSame(0, ProblemReport::query()->count());
    }

    public function test_description_is_required_and_capped_at_1000_characters(): void
    {
        $this->actingAs($this->supervisor)->post(route('problems.store'), $this->payload(['description' => '']))
            ->assertSessionHasErrors('description');

        $this->actingAs($this->supervisor)->post(route('problems.store'), $this->payload(['description' => str_repeat('a', 1001)]))
            ->assertSessionHasErrors('description');
    }

    public function test_front_office_receives_problem_reported(): void
    {
        Notification::fake();
        $otherFo = User::factory()->frontOffice()->create();
        $inactiveFo = User::factory()->frontOffice()->inactive()->create();

        $this->actingAs($this->supervisor)->post(route('problems.store'), $this->payload())->assertRedirect();

        Notification::assertSentTo($this->fo, ProblemReported::class);
        Notification::assertSentTo($otherFo, ProblemReported::class);
        Notification::assertNotSentTo($inactiveFo, ProblemReported::class);
        Notification::assertNotSentTo($this->supervisor, ProblemReported::class);
    }

    public function test_on_shift_supervisors_also_receive_problem_reported_except_the_reporter(): void
    {
        Notification::fake();
        $other = User::factory()->supervisor()->create();
        $offShift = User::factory()->supervisor()->create();
        Shift::factory()->create(['user_id' => $this->supervisor->id]);
        Shift::factory()->create(['user_id' => $other->id]);

        $this->actingAs($this->fo)->post(route('problems.store'), $this->payload())->assertRedirect();

        Notification::assertSentTo([$this->supervisor, $other], ProblemReported::class);
        Notification::assertNotSentTo($offShift, ProblemReported::class);
        Notification::assertNotSentTo($this->fo, ProblemReported::class);
        Notification::assertSentTimes(ProblemReported::class, 2);
    }

    public function test_notification_has_the_agreed_shape(): void
    {
        $this->actingAs($this->supervisor)->post(route('problems.store'), $this->payload())->assertRedirect();

        $data = $this->fo->notifications()->sole()->data;

        $this->assertSame('problem_reported', $data['kind']);
        $this->assertSame('204', $data['room_number']);
        $this->assertSame('Problem reported in room 204', $data['title']);
        $this->assertStringContainsString('Leak under the bathroom sink.', $data['body']);
        $this->assertStringContainsString('/problems', $data['url']);
    }

    public function test_supervisor_can_report_on_behalf_of_a_housekeeper_they_cover(): void
    {
        Notification::fake();

        $this->actingAs($this->supervisor)->post(route('problems.store'), $this->payload([
            'on_behalf_of_id' => $this->housekeeper->id,
        ]))->assertRedirect();

        $report = ProblemReport::query()->sole();
        $this->assertSame($this->supervisor->id, $report->reported_by);
        $this->assertSame($this->housekeeper->id, $report->on_behalf_of_id);
    }

    public function test_supervisor_cannot_report_for_a_housekeeper_of_a_supervisor_on_shift(): void
    {
        $other = User::factory()->supervisor()->create();
        Shift::factory()->create(['user_id' => $other->id]);
        $theirs = User::factory()->housekeeper($other)->create();

        $this->actingAs($this->supervisor)->post(route('problems.store'), $this->payload([
            'on_behalf_of_id' => $theirs->id,
        ]))->assertSessionHasErrors('on_behalf_of_id');

        $this->assertSame(0, ProblemReport::query()->count());
    }

    public function test_supervisor_can_report_for_a_housekeeper_whose_supervisor_is_off_shift(): void
    {
        Notification::fake();
        $other = User::factory()->supervisor()->create();
        $theirs = User::factory()->housekeeper($other)->create();

        $this->actingAs($this->supervisor)->post(route('problems.store'), $this->payload([
            'on_behalf_of_id' => $theirs->id,
        ]))->assertRedirect();

        $this->assertSame($theirs->id, ProblemReport::query()->sole()->on_behalf_of_id);
    }

    public function test_on_behalf_of_must_be_a_housekeeper_and_front_office_cannot_use_it(): void
    {
        $this->actingAs($this->supervisor)->post(route('problems.store'), $this->payload([
            'on_behalf_of_id' => $this->fo->id,
        ]))->assertSessionHasErrors('on_behalf_of_id');

        $this->actingAs($this->fo)->post(route('problems.store'), $this->payload([
            'on_behalf_of_id' => $this->housekeeper->id,
        ]))->assertSessionHasErrors('on_behalf_of_id');

        $this->assertSame(0, ProblemReport::query()->count());
    }

    public function test_report_can_set_the_room_out_of_order(): void
    {
        Notification::fake();

        $this->actingAs($this->supervisor)->post(route('problems.store'), $this->payload([
            'set_out_of_order' => true,
        ]))->assertRedirect();

        $this->assertSame(RoomStatus::OutOfOrder, $this->room->fresh()->status);
        $this->assertDatabaseHas('status_records', ['room_id' => $this->room->id, 'to_status' => 'out_of_order']);
    }

    public function test_out_of_order_on_a_cleaning_room_rolls_everything_back(): void
    {
        $this->room->forceFill(['status' => RoomStatus::Cleaning])->save();

        $this->actingAs($this->supervisor)->post(route('problems.store'), $this->payload([
            'set_out_of_order' => true,
        ]))->assertSessionHasErrors('room');

        $this->assertSame(0, ProblemReport::query()->count());
        $this->assertSame(0, ProblemReportPhoto::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(RoomStatus::Cleaning, $this->room->fresh()->status);
    }

    public function test_front_office_sets_out_of_order_from_a_report_later(): void
    {
        $report = ProblemReport::factory()->create(['room_id' => $this->room->id]);

        $this->actingAs($this->fo)->post(route('problems.out-of-order', $report), [
            'expected_status' => 'dirty',
        ])->assertRedirect();

        $this->assertSame(RoomStatus::OutOfOrder, $this->room->fresh()->status);
    }

    public function test_supervisor_cannot_use_the_report_out_of_order_action(): void
    {
        $report = ProblemReport::factory()->create(['room_id' => $this->room->id]);

        $this->actingAs($this->supervisor)->post(route('problems.out-of-order', $report), [
            'expected_status' => 'dirty',
        ])->assertForbidden();
    }

    public function test_front_office_resolves_a_report(): void
    {
        $report = ProblemReport::factory()->create(['room_id' => $this->room->id]);

        $this->actingAs($this->fo)->post(route('problems.resolve', $report), ['note' => 'Plumber fixed it.'])
            ->assertRedirect();

        $report->refresh();
        $this->assertSame(ProblemReportStatus::Resolved, $report->status);
        $this->assertSame($this->fo->id, $report->resolved_by);
        $this->assertNotNull($report->resolved_at);
        $this->assertSame('Plumber fixed it.', $report->resolution_note);
    }

    public function test_resolved_report_cannot_be_resolved_again(): void
    {
        $report = ProblemReport::factory()->resolved($this->fo)->create(['room_id' => $this->room->id]);

        $this->actingAs($this->fo)->post(route('problems.resolve', $report), ['note' => 'Again'])
            ->assertSessionHasErrors('report');

        $this->assertNull($report->fresh()->resolution_note);
    }

    public function test_supervisor_cannot_resolve(): void
    {
        $report = ProblemReport::factory()->create(['room_id' => $this->room->id]);

        $this->actingAs($this->supervisor)->post(route('problems.resolve', $report))->assertForbidden();

        $this->assertSame(ProblemReportStatus::Open, $report->fresh()->status);
    }

    public function test_index_lists_reports_with_photo_urls_and_filters(): void
    {
        $open = ProblemReport::factory()->create(['room_id' => $this->room->id, 'reported_by' => $this->supervisor->id]);
        ProblemReportPhoto::factory()->create(['problem_report_id' => $open->id, 'path' => "problem-reports/{$open->id}/x.jpg"]);
        $resolved = ProblemReport::factory()->resolved($this->fo)->create();
        $outsider = User::factory()->supervisor()->create();
        $foreign = ProblemReport::factory()->create(['reported_by' => $outsider->id]);

        $this->actingAs($this->fo)->get(route('problems.index'))
            ->assertInertia(fn ($page) => $page
                ->component('problems/index')
                ->has('reports.data', 3)
                ->where('reports.data', fn ($rows) => collect($rows)->firstWhere('id', $open->id)['photos'][0]['url']
                    === "/problem-photos/{$open->photos()->value('id')}"));

        $this->actingAs($this->fo)->get(route('problems.index', ['status' => 'resolved']))
            ->assertInertia(fn ($page) => $page->has('reports.data', 1)->where('reports.data.0.id', $resolved->id));

        $this->actingAs($this->fo)->get(route('problems.index', ['room' => $this->room->id]))
            ->assertInertia(fn ($page) => $page->has('reports.data', 1)->where('reports.data.0.id', $open->id));

        $this->actingAs($this->supervisor)->get(route('problems.index', ['mine' => 1]))
            ->assertInertia(fn ($page) => $page->has('reports.data', 1)->where('reports.data.0.id', $open->id));

        $this->assertNotNull($foreign);
    }

    public function test_mine_includes_reports_filed_for_my_housekeepers(): void
    {
        $filedForMine = ProblemReport::factory()->create([
            'reported_by' => $this->fo->id,
            'on_behalf_of_id' => $this->housekeeper->id,
        ]);
        ProblemReport::factory()->create();

        $this->actingAs($this->supervisor)->get(route('problems.index', ['mine' => 1]))
            ->assertInertia(fn ($page) => $page->has('reports.data', 1)->where('reports.data.0.id', $filedForMine->id));
    }

    public function test_housekeeper_cannot_open_the_index(): void
    {
        $this->actingAs($this->housekeeper)->get(route('problems.index'))->assertRedirect(route('login'));
    }
}
