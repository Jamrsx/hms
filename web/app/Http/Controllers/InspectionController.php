<?php

namespace App\Http\Controllers;

use App\Support\InspectionQueue;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Rooms waiting for inspection. A supervisor sees their own team's rooms unless they ask for `all=1`;
 * Front Office always sees every room. Approving and sending back go through the task routes.
 */
class InspectionController extends Controller
{
    /** Props the screen refreshes on every poll and after every action. */
    public const PROPS = ['rooms'];

    public function __construct(private InspectionQueue $queue) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $all = ! $user->isSupervisor() || $request->boolean('all');

        return Inertia::render('inspections/index', [
            'all' => $all,
            'canFilter' => $user->isSupervisor(),
            'rooms' => fn () => $this->queue->rooms($all ? null : $user),
        ]);
    }
}
