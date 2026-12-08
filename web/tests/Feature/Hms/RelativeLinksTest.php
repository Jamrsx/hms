<?php

namespace Tests\Feature\Hms;

use App\Actions\Requests\ConfirmStaffRequest;
use App\Enums\RequestSide;
use App\Models\ProblemReport;
use App\Models\ProblemReportPhoto;
use App\Models\Room;
use App\Models\StaffRequest;
use App\Models\User;
use App\Notifications\ProblemReported;
use App\Notifications\QueueReturned;
use App\Notifications\RoomReadyForInspection;
use App\Notifications\RoomSentBack;
use App\Notifications\RoomUrgent;
use App\Notifications\StaffRequestConfirmed;
use App\Notifications\StaffRequestReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The site may be opened from a different address than APP_URL.
 */
class RelativeLinksTest extends TestCase
{
    use RefreshDatabase;

    private const OPENED_AT = 'http://127.0.0.1:8000';

    private User $fo;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'http://hms.test',
            'filesystems.disks.public.url' => 'http://hms.test/storage',
        ]);

        $this->fo = User::factory()->frontOffice()->create();
    }

    public function test_photo_urls_are_root_relative_on_every_screen_that_shows_them(): void
    {
        $report = ProblemReport::factory()->create();
        $path = "problem-reports/{$report->id}/lamp.jpg";
        ProblemReportPhoto::factory()->create(['problem_report_id' => $report->id, 'path' => $path]);

        $this->actingAs($this->fo)
            ->get(self::OPENED_AT.'/problems')
            ->assertInertia(fn (Assert $page) => $page->where('reports.data.0.photos.0.url', "/problem-photos/{$report->photos()->value('id')}"));

        $this->actingAs($this->fo)
            ->get(self::OPENED_AT."/rooms?room={$report->room_id}")
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('selectedRoom', fn (Assert $reload) => $reload
                ->where('selectedRoom.openProblems.0.photos.0.url', "/problem-photos/{$report->photos()->value('id')}")));
    }

    public function test_every_notification_class_stores_a_root_relative_url(): void
    {
        $room = Room::factory()->create();
        $report = ProblemReport::factory()->create(['room_id' => $room->id]);
        $request = StaffRequest::factory()->create();

        $expected = [
            ProblemReported::class => [new ProblemReported($report, $room), "/problems?room={$room->id}"],
            QueueReturned::class => [new QueueReturned('Ana', ['101']), '/rooms'],
            RoomReadyForInspection::class => [new RoomReadyForInspection($room, 'Ana'), "/rooms?room={$room->id}"],
            RoomSentBack::class => [new RoomSentBack($room, 'Marco', 'Bathroom'), "/rooms?room={$room->id}"],
            RoomUrgent::class => [new RoomUrgent($room, 'Carla'), "/rooms?room={$room->id}"],
            StaffRequestConfirmed::class => [new StaffRequestConfirmed($request, 'Marco'), '/requests?tab=sent'],
            StaffRequestReceived::class => [new StaffRequestReceived($request), '/requests'],
        ];

        $classes = collect(File::files(app_path('Notifications')))
            ->map(fn ($file) => 'App\\Notifications\\'.$file->getFilenameWithoutExtension())
            ->all();
        $this->assertEqualsCanonicalizing($classes, array_keys($expected), 'Cover new notification classes here.');

        foreach ($expected as $class => [$notification, $url]) {
            $this->fo->notifyNow($notification);

            $stored = $this->fo->notifications()->where('type', $class)->sole();
            $this->assertSame($url, $stored->data['url'], $class);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function senderRoles(): array
    {
        return [
            'Front Office sender' => ['frontOffice'],
            'supervisor sender' => ['supervisor'],
        ];
    }

    #[DataProvider('senderRoles')]
    public function test_the_confirmed_request_link_opens_the_senders_sent_list(string $senderRole): void
    {
        $sender = User::factory()->{$senderRole}()->create();
        $receiver = $senderRole === 'frontOffice'
            ? User::factory()->supervisor()->create()
            : $this->fo;
        $request = StaffRequest::factory()->create([
            'from_user_id' => $sender->id,
            'to_side' => $senderRole === 'frontOffice' ? RequestSide::Housekeeping : RequestSide::FrontOffice,
            'message' => 'Spare key card for 305',
        ]);

        app(ConfirmStaffRequest::class)->handle($request, $receiver);

        $url = $sender->notifications()->where('type', StaffRequestConfirmed::class)->sole()->data['url'];
        $this->assertStringStartsWith('/', $url);

        $this->actingAs($sender)
            ->get(self::OPENED_AT.$url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('requests/index')
                ->where('filters.tab', 'sent')
                ->where('requests.data.0.id', $request->id)
                ->where('requests.data.0.status', 'confirmed')
                ->where('requests.data.0.message', 'Spare key card for 305'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function storedUrls(): array
    {
        return [
            'older absolute link' => ['http://hms.test/rooms?room=5', '/rooms?room=5'],
            'older absolute link with a port' => ['http://localhost:8000/problems?room=7#photos', '/problems?room=7#photos'],
            'older link to the root' => ['http://hms.test', '/'],
            'current relative link' => ['/rooms?room=5', '/rooms?room=5'],
            'other site' => ['https://evil.example/requests', '/requests'],
            'protocol-relative link' => ['//evil.example/rooms', '/rooms'],
            'other site hidden in the path' => ['http://hms.test//evil.example/rooms', '/evil.example/rooms'],
            'backslash host' => ['/\\evil.example/rooms', '/evil.example/rooms'],
            'script link' => ['javascript:alert(1)', '/alert(1)'],
            'unreadable link' => ['http:///rooms', '/'],
        ];
    }

    #[DataProvider('storedUrls')]
    public function test_opening_a_notification_stays_on_the_current_address(string $stored, string $opened): void
    {
        $this->fo->notifyNow(new QueueReturned('Ana', ['101']));
        $notification = $this->fo->notifications()->sole();
        $notification->update(['data' => [...$notification->data, 'url' => $stored]]);

        $this->actingAs($this->fo)
            ->get(self::OPENED_AT.'/dashboard')
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('notifications', fn (Assert $reload) => $reload
                ->where('notifications.latest.0.id', $notification->id)
                ->where('notifications.latest.0.data.kind', 'queue_returned')
                ->where('notifications.latest.0.data.url', $opened)
                ->etc()));
    }
}
