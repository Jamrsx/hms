<?php

namespace App\Http\Controllers;

use App\Actions\Shifts\ShiftManager;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ShiftController extends Controller
{
    public function timeIn(Request $request, ShiftManager $shifts): RedirectResponse
    {
        $worker = $this->worker($request);
        $shifts->timeIn($worker, $request->user());

        return $this->backWithSuccess("{$worker->name} timed in.");
    }

    public function timeOut(Request $request, ShiftManager $shifts): RedirectResponse
    {
        $worker = $this->worker($request);
        $shifts->timeOut($worker, $request->user());

        return $this->backWithSuccess("{$worker->name} timed out.");
    }

    private function worker(Request $request): User
    {
        $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);

        return User::query()->findOrFail($request->integer('user_id'));
    }
}
