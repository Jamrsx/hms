<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use App\Support\HousekeeperRows;
use App\Support\MakeupToday;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A supervisor's home: their own housekeepers (on shift or not), and while they are on shift the housekeepers
 * of supervisors who are not, shown under "Covering". Covering is display only; who may do what is decided by
 * AssignmentRules and ShiftManager, never by this screen.
 */
class TeamBoardController extends Controller
{
    /** Props the screen refreshes on every poll. */
    public const PROPS = ['me', 'team', 'covering'];

    public function __construct(private HousekeeperRows $rows) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('team/index', [
            'me' => fn () => [
                'onShift' => $user->isOnShift(),
                'since' => $user->currentShift()->first()?->timed_in_at->toIso8601String(),
            ],
            'team' => fn () => $this->rowsFor($this->housekeepers()->where('supervisor_id', $user->id), canTime: true),
            'makeup' => fn () => MakeupToday::rows($user),
            'covering' => fn () => $user->isOnShift()
                ? $this->rowsFor($this->housekeepers()
                    ->where('supervisor_id', '!=', $user->id)
                    ->whereDoesntHave('supervisor.currentShift'), canTime: false)
                : [],
        ]);
    }

    /**
     * @return Builder<User>
     */
    private function housekeepers(): Builder
    {
        return User::query()
            ->where('role', Role::Housekeeper)
            ->where('is_active', true)
            ->with('supervisor:id,name');
    }

    /**
     * On shift first, then by name.
     *
     * @param  Builder<User>  $query
     * @return array<int, array<string, mixed>>
     */
    private function rowsFor(Builder $query, bool $canTime): array
    {
        $rows = collect($this->rows->for($query->get()));

        return $rows
            ->sortBy([
                fn (array $a, array $b) => $b['onShift'] <=> $a['onShift'],
                fn (array $a, array $b) => strcasecmp($a['name'], $b['name']),
            ])
            ->map(fn (array $row) => $row + ['canTime' => $canTime])
            ->values()
            ->all();
    }
}
