<?php

namespace Tests\Feature\Hms;

use App\Actions\Rooms\AssignmentRules;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssignmentRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $supervisor;

    private User $otherSupervisor;

    private User $offShiftSupervisor;

    private User $ownHousekeeper;

    private User $ownOffShift;

    private User $otherTeamHousekeeper;

    private User $uncoveredTeamHousekeeper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->supervisor = User::factory()->supervisor()->create();
        $this->otherSupervisor = User::factory()->supervisor()->create();
        $this->offShiftSupervisor = User::factory()->supervisor()->create();

        $this->ownHousekeeper = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Ana']);
        $this->ownOffShift = User::factory()->housekeeper($this->supervisor)->create(['name' => 'Bea']);
        $this->otherTeamHousekeeper = User::factory()->housekeeper($this->otherSupervisor)->create(['name' => 'Cris']);
        $this->uncoveredTeamHousekeeper = User::factory()->housekeeper($this->offShiftSupervisor)->create(['name' => 'Dina']);
        $inactive = User::factory()->housekeeper($this->supervisor)->inactive()->create(['name' => 'Eli']);

        foreach ([$this->supervisor, $this->otherSupervisor, $this->ownHousekeeper, $this->otherTeamHousekeeper, $this->uncoveredTeamHousekeeper, $inactive] as $worker) {
            Shift::factory()->create(['user_id' => $worker->id]);
        }
        Shift::factory()->closed()->create(['user_id' => $this->offShiftSupervisor->id]);
        Shift::factory()->closed()->create(['user_id' => $this->ownOffShift->id]);
    }

    /**
     * @return list<int>
     */
    private function acceptedByCanAssign(User $actor): array
    {
        $rules = app(AssignmentRules::class);

        return User::query()->orderBy('name')->get()
            ->filter(fn (User $housekeeper) => $rules->canAssign($actor, $housekeeper))
            ->pluck('id')
            ->values()
            ->all();
    }

    public function test_front_office_gets_every_timed_in_active_housekeeper(): void
    {
        $fo = User::factory()->frontOffice()->create();

        $assignable = app(AssignmentRules::class)->assignableFor($fo)->pluck('id')->all();

        $this->assertSame([$this->ownHousekeeper->id, $this->otherTeamHousekeeper->id, $this->uncoveredTeamHousekeeper->id], $assignable);
        $this->assertSame($this->acceptedByCanAssign($fo), $assignable);
    }

    public function test_supervisor_gets_own_team_and_teams_whose_supervisor_is_off_shift(): void
    {
        $assignable = app(AssignmentRules::class)->assignableFor($this->supervisor)->pluck('id')->all();

        $this->assertSame([$this->ownHousekeeper->id, $this->uncoveredTeamHousekeeper->id], $assignable);
        $this->assertSame($this->acceptedByCanAssign($this->supervisor), $assignable);
    }

    public function test_housekeeper_gets_nobody(): void
    {
        $this->assertCount(0, app(AssignmentRules::class)->assignableFor($this->ownHousekeeper));
    }
}
