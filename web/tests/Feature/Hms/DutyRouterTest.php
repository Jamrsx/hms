<?php

namespace Tests\Feature\Hms;

use App\Actions\Requests\DutyRouter;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DutyRouterTest extends TestCase
{
    use RefreshDatabase;

    private DutyRouter $router;

    protected function setUp(): void
    {
        parent::setUp();

        $this->router = new DutyRouter;
    }

    private function timeIn(User $worker): void
    {
        Shift::factory()->create(['user_id' => $worker->id]);
    }

    /**
     * @return list<int>
     */
    private function ids(iterable $users): array
    {
        return collect($users)->pluck('id')->sort()->values()->all();
    }

    public function test_no_supervisor_on_shift_routes_housekeeping_work_to_active_front_office(): void
    {
        $fo = User::factory()->frontOffice()->create();
        $otherFo = User::factory()->frontOffice()->create();
        User::factory()->frontOffice()->inactive()->create();
        User::factory()->supervisor()->create();

        $this->assertSame($this->ids([$fo, $otherFo]), $this->ids($this->router->housekeepingRecipients()));
    }

    public function test_every_active_on_shift_supervisor_receives_housekeeping_work(): void
    {
        $first = User::factory()->supervisor()->create();
        $second = User::factory()->supervisor()->create();
        $offShift = User::factory()->supervisor()->create();
        $inactive = User::factory()->supervisor()->inactive()->create();
        $fo = User::factory()->frontOffice()->create();
        $this->timeIn($first);
        $this->timeIn($second);
        $this->timeIn($inactive);

        $recipients = $this->router->housekeepingRecipients();

        $this->assertSame($this->ids([$first, $second]), $this->ids($recipients));
        $this->assertNotContains($fo->id, $recipients->pluck('id')->all());
        $this->assertNotContains($offShift->id, $recipients->pluck('id')->all());
    }

    public function test_a_closed_shift_does_not_count_as_on_duty(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $fo = User::factory()->frontOffice()->create();
        Shift::factory()->closed()->create(['user_id' => $supervisor->id]);

        $this->assertSame([$fo->id], $this->ids($this->router->housekeepingRecipients()));
    }

    public function test_inspection_prefers_the_housekeepers_own_supervisor(): void
    {
        $own = User::factory()->supervisor()->create();
        $other = User::factory()->supervisor()->create();
        $housekeeper = User::factory()->housekeeper($own)->create();
        $this->timeIn($own);
        $this->timeIn($other);

        $this->assertSame([$own->id], $this->ids($this->router->inspectionRecipients($housekeeper)));
    }

    public function test_inspection_falls_back_to_on_shift_supervisors_then_front_office(): void
    {
        $own = User::factory()->supervisor()->create();
        $other = User::factory()->supervisor()->create();
        $fo = User::factory()->frontOffice()->create();
        $housekeeper = User::factory()->housekeeper($own)->create();

        $this->assertSame([$fo->id], $this->ids($this->router->inspectionRecipients($housekeeper)));

        $this->timeIn($other);

        $this->assertSame([$other->id], $this->ids($this->router->inspectionRecipients($housekeeper)));
        $this->assertSame([$other->id], $this->ids($this->router->inspectionRecipients()));
    }

    public function test_front_office_recipients_are_all_active_front_office(): void
    {
        $fo = User::factory()->frontOffice()->create();
        User::factory()->frontOffice()->inactive()->create();
        User::factory()->supervisor()->create();

        $this->assertSame([$fo->id], $this->ids($this->router->frontOfficeRecipients()));
    }
}
