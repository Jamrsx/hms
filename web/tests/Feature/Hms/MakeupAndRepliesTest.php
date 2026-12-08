<?php

namespace Tests\Feature\Hms;

use App\Enums\CleaningTaskStatus;
use App\Enums\CleaningTaskType;
use App\Enums\RoomStatus;
use App\Models\CleaningTask;
use App\Models\Floor;
use App\Models\ProblemReport;
use App\Models\ProblemReportPhoto;
use App\Models\Room;
use App\Models\StaffRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class MakeupAndRepliesTest extends TestCase
{
    use RefreshDatabase;

    public function test_floor_housekeeper_gets_daily_makeup_and_checked_out_rooms(): void
    {
        $frontOffice = User::factory()->frontOffice()->create();
        $housekeeper = User::factory()->housekeeper()->create();
        $floor = Floor::factory()->create(['name' => 'Second Floor']);

        $this->actingAs($frontOffice)->put(route('setup.floors.update', $floor), [
            'name' => 'Second Floor',
            'sort_order' => 2,
            'housekeeper_id' => $housekeeper->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame($housekeeper->id, $floor->fresh()->housekeeper_id);

        $occupied = Room::factory()->create(['number' => '201', 'floor_id' => $floor->id]);
        $occupied->forceFill(['status' => RoomStatus::Occupied])->save();
        $checkingOut = Room::factory()->create(['number' => '202', 'floor_id' => $floor->id]);
        $checkingOut->forceFill(['status' => RoomStatus::Occupied])->save();

        // 8 AM: one make-up per occupied room, only once a day.
        $this->artisan('hms:daily-makeup')->assertSuccessful();
        $this->artisan('hms:daily-makeup')->assertSuccessful();
        $this->assertSame(2, CleaningTask::query()->where('type', CleaningTaskType::StayOver)->where('housekeeper_id', $housekeeper->id)->count());

        // The guest in 201 declines: Front Office sees it on the Housekeeping screen.
        CleaningTask::query()->whereBelongsTo($occupied)->update(['status' => CleaningTaskStatus::Refused, 'refused_at' => now()]);
        $this->get(route('housekeeping.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('makeup', fn ($rows) => collect($rows)->firstWhere('room', '201')['label'] === 'Guest declined'));

        // 202 checks out: its make-up is cancelled and the floor housekeeper gets the checkout clean.
        $this->post(route('rooms.checked-out', $checkingOut), ['expected_status' => 'occupied'])
            ->assertSessionHasNoErrors();
        $this->assertSame(RoomStatus::Assigned, $checkingOut->fresh()->status);
    }

    public function test_requests_can_be_confirmed_with_a_reply_or_declined_with_a_reason(): void
    {
        $frontOffice = User::factory()->frontOffice()->create();
        $housekeeper = User::factory()->housekeeper()->create();
        $first = StaffRequest::factory()->create(['from_user_id' => $housekeeper->id, 'to_side' => 'front_office', 'message' => 'Need toiletries']);
        $second = StaffRequest::factory()->create(['from_user_id' => $housekeeper->id, 'to_side' => 'front_office', 'message' => 'Extra pillow']);

        $this->actingAs($frontOffice)
            ->post(route('requests.confirm', $first), ['reply' => 'OK, please pick up at Front Office'])
            ->assertSessionHasNoErrors();
        $this->post(route('requests.decline', $second), ['reply' => ''])->assertSessionHasErrors('reply');
        $this->post(route('requests.decline', $second), ['reply' => 'None left today'])->assertSessionHasNoErrors();

        $this->assertSame('OK, please pick up at Front Office', $first->fresh()->reply);
        $this->assertSame('declined', $second->fresh()->status->value);
        $this->assertSame('None left today', $second->fresh()->reply);
    }

    public function test_problem_photos_are_served_without_the_storage_link(): void
    {
        Storage::fake('public');
        $frontOffice = User::factory()->frontOffice()->create();
        $report = ProblemReport::factory()->create();
        Storage::disk('public')->put("problem-reports/{$report->id}/a.jpg", UploadedFile::fake()->image('a.jpg')->getContent());
        $photo = ProblemReportPhoto::factory()->create(['problem_report_id' => $report->id, 'path' => "problem-reports/{$report->id}/a.jpg"]);

        $this->actingAs($frontOffice)->get($photo->url())->assertOk();
    }
}
